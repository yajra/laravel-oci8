<?php

namespace Yajra\Oci8\Schema\Grammars;

use Illuminate\Database\Query\Expression;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\Grammar;
use Illuminate\Support\Fluent;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Yajra\Oci8\Oci8Connection;
use Yajra\Oci8\OracleReservedWords;
use Yajra\Oci8\Schema\OraclePreferences;

/**
 * @property Oci8Connection $connection
 */
class OracleGrammar extends Grammar
{
    use OracleReservedWords;

    /**
     * The keyword identifier wrapper format.
     */
    protected string $wrapper = '%s';

    /**
     * The possible column modifiers.
     *
     * @var array
     */
    protected $modifiers = ['Collate', 'Invisible', 'Increment', 'VirtualAs', 'StoredAs', 'Nullable', 'Default', 'GeneratedAs', 'Json'];

    /**
     * The possible column serials.
     */
    protected array $serials = ['bigInteger', 'integer', 'mediumInteger', 'smallInteger', 'tinyInteger'];

    /**
     * If this Grammar supports schema changes wrapped in a transaction.
     */
    protected $transactions = false;

    /**
     * The commands to be executed outside of create or alter command.
     *
     * @var array
     */
    protected $fluentCommands = ['Comment', 'SpatialMetadata'];

    /**
     * Compile a create database command.
     *
     * @throws RuntimeException
     */
    public function compileCreateDatabase($name): string
    {
        throw new RuntimeException('Oracle does not support creating databases via the schema builder.');
    }

    /**
     * Compile a drop database if exists command.
     *
     * @throws RuntimeException
     */
    public function compileDropDatabaseIfExists($name): string
    {
        throw new RuntimeException('Oracle does not support dropping databases via the schema builder.');
    }

    /**
     * Compile a create table command.
     */
    public function compileCreate(Blueprint $blueprint, Fluent $command): string
    {
        $columns = implode(', ', $this->getColumns($blueprint));

        $create = $blueprint->temporary ? 'create global temporary table ' : 'create table ';

        $sql = $create.$this->wrapTable($blueprint)." ( $columns";

        /*
         * To be able to name the primary/foreign keys when the table is
         * initially created we will need to check for a primary/foreign
         * key commands and add the columns to the table's declaration
         * here so they can be created on the tables.
         */
        $sql .= $this->addForeignKeys($blueprint);

        $sql .= $this->addPrimaryKeys($blueprint);

        $sql .= ' )';

        if ($blueprint->temporary) {
            $sql .= ' on commit preserve rows';
        }

        return $sql;
    }

    /**
     * Wrap a table in keyword identifiers.
     *
     * @param  mixed  $table
     * @param  string|null  $prefix
     */
    public function wrapTable($table, $prefix = null): string
    {
        $tableName = $table instanceof Blueprint ? $table->getTable() : $table;
        $schemaPrefix = $this->getSchemaPrefix();

        if ($schemaPrefix && is_string($tableName) && ! str_contains($tableName, '.')) {
            return $schemaPrefix.'.'.parent::wrapTable($table, $prefix);
        }

        return parent::wrapTable($table, $prefix);
    }

    /**
     * Get the schema prefix.
     */
    public function getSchemaPrefix(): string
    {
        if ($this->connection->getSchemaPrefix()) {
            return $this->wrap($this->connection->getSchemaPrefix());
        }

        return '';
    }

    /**
     * Get max object name length.
     */
    public function getMaxLength(): int
    {
        return $this->connection->getMaxLength();
    }

    /**
     * Set the schema prefix.
     */
    public function setSchemaPrefix(string $prefix): void
    {
        $this->connection->setSchemaPrefix($prefix);
    }

    /**
     * Set the max object name length.
     */
    public function setMaxLength(int $length): void
    {
        $this->connection->setMaxLength($length);
    }

    /**
     * Get the foreign key syntax for a table creation statement.
     */
    protected function addForeignKeys(Blueprint $blueprint): string
    {
        $sql = '';

        $foreignKeys = $this->getCommandsByName($blueprint, 'foreign');

        // Once we have all the foreign key commands for the table creation statement
        // we'll loop through each of them and add them to the create table SQL we
        // are building
        foreach ($foreignKeys as $foreign) {
            $on = $this->wrapTable($foreign->on);

            $columns = $this->columnize($foreign->columns);

            $onColumns = $this->columnize((array) $foreign->references);

            $index = $this->wrap($foreign->index);

            $sql .= ", constraint {$index} foreign key ( {$columns} ) references {$on} ( {$onColumns} )";

            $sql = $this->appendForeignKeyActions($foreign, $sql);

            $sql = $this->appendDeferrableClause($foreign, $sql);
            $sql = $this->appendNotValidClause($foreign, $sql);
        }

        return $sql;
    }

    /**
     * Get the primary key syntax for a table creation statement.
     */
    protected function addPrimaryKeys(Blueprint $blueprint): ?string
    {
        $primary = $this->getCommandByName($blueprint, 'primary');

        if (! is_null($primary)) {
            $columns = $this->columnize($primary->columns);

            return ', constraint '.$this->wrap($primary->index)." primary key ( {$columns} )";
        }

        return null;
    }

    /**
     * Compile the query to determine the schemas.
     */
    public function compileSchemas(): string
    {
        return 'select lower(username) as "name", decode(username, user, 1, 0) as "default" from all_users order by username';
    }

    /**
     * Compile the query to determine if a table exists.
     */
    public function compileTableExists($schema, $table): ?string
    {
        return sprintf(
            'select count(*) from all_tables where upper(owner) = upper(%s) and upper(table_name) = upper(%s)',
            $this->quoteString($schema),
            $this->quoteString($table)
        );
    }

    /**
     * Compile the query to determine the list of columns.
     */
    public function compileColumnExists(string $database, string $table): string
    {
        $hiddenColumnFilter = $this->getHiddenColumnFilter();
        $database = $this->quoteMetadataValue($database);
        $table = $this->quoteMetadataValue($table);

        return "select column_name from all_tab_cols where upper(owner) = upper({$database}) and upper(table_name) = upper({$table}) and {$hiddenColumnFilter} order by column_id";
    }

    /**
     * Compile the query to determine the columns.
     *
     * @param  string|null  $schema
     * @param  string  $table
     */
    public function compileColumns($schema, $table): string
    {
        $schema ??= $this->connection->getSchema();

        return $this->compileColumnsQuery(
            $this->quoteMetadataValue((string) $schema),
            $this->quoteMetadataValue((string) $table)
        );
    }

    /**
     * Compile the columns query with placeholders for the table and schema.
     */
    public function compileColumnsWithBindings(): string
    {
        return $this->compileColumnsQuery('?', '?');
    }

    private function compileColumnsQuery(string $schema, string $table): string
    {
        $autoIncrement = $this->connection->isVersionAboveOrEqual('12c')
            ? "decode(t.identity_column, 'YES', 1, 0) as auto_increment,"
            : 'null as auto_increment,';
        $collation = $this->connection->isVersionAboveOrEqual('12cR2')
            ? 'lower(t.collation) as collation,'
            : 'null as collation,';
        $hiddenColumnFilter = $this->getHiddenColumnFilter('t.');

        return "
            select
                t.column_name as name,
                nvl(t.data_type_mod, data_type) as type_name,
                {$autoIncrement}
                t.data_type as type,
                t.data_length,
                t.char_length,
                t.data_precision as precision,
                t.data_scale as places,
                {$collation}
                decode(t.virtual_column, 'YES', 'virtual', null) as generated,
                decode(t.nullable, 'Y', 1, 0) as nullable,
                t.data_default as \"default\",
                c.comments as \"comment\"
            from all_tab_cols t
            left join all_col_comments c on t.owner = c.owner and t.table_name = c.table_name AND t.column_name = c.column_name
            where upper(t.table_name) = upper({$table})
                and upper(t.owner) = upper({$schema})
                and {$hiddenColumnFilter}
            order by
                t.column_id
        ";
    }

    /**
     * Get the predicate that excludes Oracle's system-generated hidden columns.
     */
    protected function getHiddenColumnFilter(string $prefix = ''): string
    {
        return $this->connection->isVersionAboveOrEqual('12c')
            ? "({$prefix}hidden_column = 'NO' or {$prefix}user_generated = 'YES')"
            : "{$prefix}hidden_column = 'NO'";
    }

    /**
     * Quote a metadata query value after escaping embedded string delimiters.
     */
    protected function quoteMetadataValue(string $value): string
    {
        return $this->quoteString(str_replace("'", "''", $value));
    }

    /**
     * Compile the query to determine the views.
     *
     * @param  string|string[]|null  $schema
     */
    public function compileViews($schema): string
    {
        return sprintf(
            'select lower(view_name) as name, lower(owner) as schema, text as definition from all_views where %s order by owner, view_name',
            $this->compileOwnerWhereClause($schema)
        );
    }

    /**
     * Compile the query to determine the user-defined types.
     *
     * @param  string|string[]|null  $schema
     */
    public function compileTypes($schema): string
    {
        $ownerWhere = $this->compileOwnerWhereClause($schema);

        return sprintf(
            "select lower(type_name) as name, lower(owner) as schema, lower(typecode) as type, lower(typecode) as category, 0 as implicit from all_types where predefined = 'NO' and typecode != 'COLLECTION' and %1\$s "
            .'union all '
            ."select lower(type_name) as name, lower(owner) as schema, lower(replace(coll_type, ' ', '_')) as type, 'collection' as category, 0 as implicit from all_coll_types where %1\$s "
            .'order by schema, name',
            $ownerWhere
        );
    }

    /**
     * Compile the query to determine the foreign keys.
     *
     * @param  string|null  $schema
     * @param  string  $table
     */
    public function compileForeignKeys($schema, $table): string
    {
        $schema ??= $this->connection->getSchema();

        return sprintf("
            select
                fk.constraint_name as name,
                LISTAGG(fkc.column_name, ',') WITHIN GROUP (ORDER BY fkc.position) as columns,
                fk.r_owner as foreign_schema,
                pkc.table_name as foreign_table,
                LISTAGG(pkc.column_name, ',') WITHIN GROUP (ORDER BY fkc.position) as foreign_columns,
                fk.delete_rule AS \"on_delete\",
                null AS \"on_update\"
            from all_constraints fk
            inner join all_cons_columns fkc
                on fkc.owner = fk.owner
                and fkc.constraint_name = fk.constraint_name
                and fkc.table_name = fk.table_name
            inner join all_cons_columns pkc
                on pkc.owner = fk.r_owner
                and pkc.constraint_name = fk.r_constraint_name
                and pkc.position = fkc.position
            where fk.owner = upper(%s)
                and fk.table_name = upper(%s)
                and fk.constraint_type = 'R'
            group by
                fk.constraint_name, fk.r_owner, pkc.table_name, fk.delete_rule
        ", $this->quoteString($schema), $this->quoteString($table));
    }

    /**
     * Compile a schema owner where clause.
     *
     * @param  string|string[]|null  $schema
     */
    protected function compileOwnerWhereClause($schema, string $column = 'owner'): string
    {
        $schema ??= $this->connection->getSchema();

        if (is_array($schema)) {
            $schemas = implode(', ', array_map(
                fn ($value) => 'upper('.$this->quoteString($value).')',
                $schema
            ));

            return "upper({$column}) in ({$schemas})";
        }

        return sprintf('upper(%s) = upper(%s)', $column, $this->quoteString($schema));
    }

    /**
     * Compile an add column command.
     */
    public function compileAdd(Blueprint $blueprint, Fluent $command): string
    {
        return sprintf('alter table %s add ( %s )',
            $this->wrapTable($blueprint),
            $this->getColumn($blueprint, $command->column)
        );
    }

    /**
     * Compile a primary key command.
     */
    public function compilePrimary(Blueprint $blueprint, Fluent $command): ?string
    {
        $create = $this->getCommandByName($blueprint, 'create');

        if (is_null($create)) {
            $columns = $this->columnize($command->columns);

            $table = $this->wrapTable($blueprint);

            return 'alter table '.$table.' add constraint '.$this->wrap($command->index)." primary key ({$columns})";
        }

        return null;
    }

    /**
     * Compile a foreign key command.
     */
    public function compileForeign(Blueprint $blueprint, Fluent $command): ?string
    {
        $create = $this->getCommandByName($blueprint, 'create');

        if (is_null($create)) {
            $table = $this->wrapTable($blueprint);

            $on = $this->wrapTable($command->on);

            // We need to prepare several of the elements of the foreign key definition
            // before we can create the SQL, such as wrapping the tables and convert
            // an array of columns to comma-delimited strings for the SQL queries.
            $columns = $this->columnize($command->columns);

            $onColumns = $this->columnize((array) $command->references);

            $sql = 'alter table '.$table.' add constraint '.$this->wrap($command->index).' ';

            $sql .= "foreign key ( {$columns} ) references {$on} ( {$onColumns} )";

            $sql = $this->appendForeignKeyActions($command, $sql);

            $sql = $this->appendDeferrableClause($command, $sql);

            return $this->appendNotValidClause($command, $sql);
        }

        return null;
    }

    /**
     * Append the referential actions supported by Oracle.
     */
    protected function appendForeignKeyActions(Fluent $command, string $sql): string
    {
        if (! is_null($command->onUpdate)) {
            $action = strtolower(trim((string) $command->onUpdate));

            throw new LogicException("Oracle does not support ON UPDATE actions [{$action}] on foreign keys.");
        }

        if (is_null($command->onDelete)) {
            return $sql;
        }

        $action = strtolower(trim((string) $command->onDelete));

        // Oracle's implicit NO ACTION rule also provides RESTRICT semantics.
        if (in_array($action, ['restrict', 'no action'], true)) {
            return $sql;
        }

        if (! in_array($action, ['cascade', 'set null'], true)) {
            throw new InvalidArgumentException("Oracle does not support the ON DELETE action [{$action}].");
        }

        return $sql." on delete {$action}";
    }

    /**
     * Compile a unique key command.
     */
    public function compileUnique(Blueprint $blueprint, Fluent $command): string
    {
        $sql = 'alter table '.$this->wrapTable($blueprint).' add constraint '.$this->wrap($command->index).' unique ( '.$this->columnize($command->columns).' )';
        $sql = $this->appendDeferrableClause($command, $sql);

        if ($command->online) {
            $indexType = $command->deferrable ? '' : 'unique ';
            $sql .= ' using index (create '.$indexType.'index '.$this->wrap($command->index)
                .' on '.$this->wrapTable($blueprint).' ( '.$this->columnize($command->columns).' ) online)';
        }

        return $sql;
    }

    protected function appendDeferrableClause(Fluent $command, string $sql): string
    {
        if (! is_null($command->deferrable)) {
            $sql .= $command->deferrable ? ' deferrable' : ' not deferrable';
        }

        if ($command->deferrable && ! is_null($command->initiallyImmediate)) {
            $sql .= $command->initiallyImmediate ? ' initially immediate' : ' initially deferred';
        }

        return $sql;
    }

    protected function appendNotValidClause(Fluent $command, string $sql): string
    {
        if (! is_null($command->notValid) && $command->notValid) {
            $sql .= ' enable novalidate';
        }

        return $sql;
    }

    /**
     * Compile a plain index key command.
     */
    public function compileIndex(Blueprint $blueprint, Fluent $command): string
    {
        $sql = 'create index '.$this->wrap($command->index).' on '.$this->wrapTable($blueprint).' ( '.$this->columnize($command->columns).' )';

        if ($command->online) {
            $sql .= ' online';
        }

        return $sql;
    }

    /**
     * Compile a fulltext index key command.
     */
    public function compileFullText(Blueprint $blueprint, Fluent $command): string
    {
        $tableName = $this->wrapTable($blueprint);
        $columns = $command->columns;
        $indexBaseName = $command->index;
        $preferenceName = OraclePreferences::preferenceName($indexBaseName);

        $sqlStatements = [];

        foreach ($columns as $key => $column) {
            $indexName = $indexBaseName;
            $parametersIndex = '';
            $column = $this->wrap($column);

            if (count($columns) > 1) {
                $indexName .= "_{$key}";
                $parametersIndex = "datastore {$preferenceName} ";
            }

            $parametersIndex .= 'sync(on commit)';

            $indexName = $this->wrap($indexName);

            $sql = "execute immediate 'create index {$indexName} on $tableName ($column) indextype is ctxsys.context parameters (''$parametersIndex'')';";

            $sqlStatements[] = $sql;
        }

        return 'begin '.implode(' ', $sqlStatements).' end;';
    }

    /**
     * Compile a drop table command.
     */
    public function compileDrop(Blueprint $blueprint, Fluent $command): string
    {
        return $this->dropWithSpatialMetadata($blueprint, 'drop table '.$this->wrapTable($blueprint));
    }

    /**
     * Compile the SQL needed to drop all tables.
     */
    public function compileDropAllTables(?string $schema = null): string
    {
        $cleanup = $this->hasSpatialMetadata()
            ? "\n            DELETE FROM mdsys.user_sdo_geom_metadata WHERE c.owner = user AND table_name = c.table_name;"
            : '';

        $owner = $this->quoteString(strtoupper($schema ?? $this->connection->getSchema()));

        return 'BEGIN
            FOR c IN (SELECT owner, table_name FROM all_tables WHERE owner = '.$owner.' AND secondary = \'N\') LOOP
            EXECUTE IMMEDIATE (\'DROP TABLE "\' || replace(c.owner, \'"\', \'""\') || \'"."\' || replace(c.table_name, \'"\', \'""\') || \'" CASCADE CONSTRAINTS PURGE\');'.$cleanup.'
            END LOOP;

            FOR s IN (SELECT sequence_owner, sequence_name FROM all_sequences WHERE sequence_owner = '.$owner.' AND sequence_name NOT LIKE \'ISEQ$$_%\' ESCAPE \'\\\') LOOP
            EXECUTE IMMEDIATE (\'DROP SEQUENCE "\' || replace(s.sequence_owner, \'"\', \'""\') || \'"."\' || replace(s.sequence_name, \'"\', \'""\') || \'"\');
            END LOOP;

            END;';
    }

    /**
     * Compile the SQL needed to drop all views.
     */
    public function compileDropAllViews(?string $schema = null): string
    {
        $owner = $this->quoteString(strtoupper($schema ?? $this->connection->getSchema()));

        return 'BEGIN
            FOR v IN (SELECT owner, view_name FROM all_views WHERE owner = '.$owner.') LOOP
            EXECUTE IMMEDIATE (\'DROP VIEW "\' || replace(v.owner, \'"\', \'""\') || \'"."\' || replace(v.view_name, \'"\', \'""\') || \'" CASCADE CONSTRAINTS\');
            END LOOP;

            END;';
    }

    /**
     * Compile the SQL needed to drop all types.
     */
    public function compileDropAllTypes(?string $schema = null): string
    {
        $owner = $this->quoteString(strtoupper($schema ?? $this->connection->getSchema()));

        return 'BEGIN
            FOR t IN (SELECT owner, type_name FROM all_types WHERE owner = '.$owner.') LOOP
            EXECUTE IMMEDIATE (\'DROP TYPE "\' || replace(t.owner, \'"\', \'""\') || \'"."\' || replace(t.type_name, \'"\', \'""\') || \'" FORCE\');
            END LOOP;

            END;';
    }

    /**
     * Compile a drop table (if exists) command.
     */
    public function compileDropIfExists(Blueprint $blueprint, Fluent $command): string
    {
        $table = $this->wrapTable($blueprint);
        $cleanup = $this->spatialMetadataCleanup($blueprint);

        // A native IF EXISTS cannot tell us whether a table was dropped. Only clean up after a real drop.
        if ($cleanup === '' && $this->connection->isVersionAboveOrEqual('23ai')) {
            return "drop table if exists {$table}";
        }

        $statement = $this->getDefaultValue("drop table {$table}");

        return "declare
            table_does_not_exist exception;
            identifier_is_too_long exception;
            pragma exception_init(table_does_not_exist, -942);
            pragma exception_init(identifier_is_too_long, -972);
        begin
            execute immediate {$statement};{$cleanup}
        exception
            when table_does_not_exist or identifier_is_too_long then null;
        end;";
    }

    /**
     * Compile a drop column command.
     */
    public function compileDropColumn(Blueprint $blueprint, Fluent $command): string
    {
        $columns = $this->wrapArray($command->columns);
        $sql = 'alter table '.$this->wrapTable($blueprint).' drop ( '.implode(', ', $columns).' )';

        return $this->dropWithSpatialMetadata($blueprint, $sql, $command->columns);
    }

    /**
     * Keep ordinary DDL unchanged. A failed drop must leave the spatial metadata intact.
     */
    private function dropWithSpatialMetadata(Blueprint $blueprint, string $sql, array $columns = []): string
    {
        $cleanup = $this->spatialMetadataCleanup($blueprint, $columns);

        if ($cleanup === '') {
            return $sql;
        }

        return "begin
            execute immediate {$this->getDefaultValue($sql)};{$cleanup}
        end;";
    }

    /**
     * Delete the whole table's metadata on DROP TABLE, or just the columns named in ALTER TABLE.
     */
    private function spatialMetadataCleanup(Blueprint $blueprint, array $columns = []): string
    {
        $table = $this->spatialMetadataTable($blueprint);

        if ($table === null || ! $this->hasSpatialMetadata($table)) {
            return '';
        }

        $sql = 'delete from mdsys.user_sdo_geom_metadata where table_name = '.$this->getDefaultValue($table);

        if ($columns !== []) {
            $names = array_map(fn (string $name) => $this->getDefaultValue(Str::upper($name)), $columns);
            $sql .= ' and column_name in ('.implode(', ', $names).')';
        }

        return "\n            {$sql};";
    }

    /**
     * Oracle Spatial is optional. Qualify its view so a local table cannot shadow the public synonym.
     * The bulk drop checks for metadata only in the connected user's schema.
     */
    private function hasSpatialMetadata(?string $table = null): bool
    {
        if ($this->connection->pretending()) {
            return false;
        }

        $where = $table === null ? "sys_context('USERENV', 'CURRENT_SCHEMA') = user" : 'table_name = ?';

        try {
            return (bool) $this->connection->scalar(
                "select 1 from mdsys.user_sdo_geom_metadata where {$where} and rownum = 1",
                $table === null ? [] : [$table],
                false
            );
        } catch (QueryException $e) {
            if ($e->getCode() === 942) {
                return false;
            }

            throw $e;
        }
    }

    /**
     * Compile a drop primary key command.
     */
    public function compileDropPrimary(Blueprint $blueprint, Fluent $command): string
    {
        return $this->dropConstraint($blueprint, $command, 'primary');
    }

    /**
     * Drop a constraint from the table.
     */
    private function dropConstraint(Blueprint $blueprint, Fluent $command, string $type): string
    {
        $table = $this->wrapTable($blueprint);

        $index = $this->wrap($command->index);

        if ($type === 'index') {
            return "drop index {$index}";
        }

        return "alter table {$table} drop constraint {$index}";
    }

    /**
     * Compile a drop unique key command.
     */
    public function compileDropUnique(Blueprint $blueprint, Fluent $command): string
    {
        return $this->dropConstraint($blueprint, $command, 'unique');
    }

    /**
     * Compile a drop index command.
     */
    public function compileDropIndex(Blueprint $blueprint, Fluent $command): string
    {
        return $this->dropConstraint($blueprint, $command, 'index');
    }

    /**
     * Compile a drop foreign key command.
     */
    public function compileDropForeign(Blueprint $blueprint, Fluent $command): string
    {
        return $this->dropConstraint($blueprint, $command, 'foreign');
    }

    /**
     * Compile a drop fulltext index command.
     */
    public function compileDropFullText(Blueprint $blueprint, Fluent $command): string
    {
        $columns = $command->columns;

        if (empty($columns)) {
            return $this->compileDropIndex($blueprint, $command);
        }

        $columns = implode(', ', array_map(
            fn ($column) => $this->quoteString(str_replace("'", "''", strtoupper((string) $column))),
            $columns
        ));

        $table = $blueprint->getTable();
        $separator = strrpos($table, '.');

        if ($separator !== false) {
            $table = substr($table, $separator + 1);
        }

        $table = $this->connection->getTablePrefix().$table;
        $table = $this->quoteString(str_replace("'", "''", strtoupper($table)));

        $dropFullTextSql = "for idx_rec in (select idx_name from ctx_user_indexes where idx_table = $table and idx_text_name in ($columns)) loop
            execute immediate 'drop index ' || idx_rec.idx_name;
        end loop;";

        return "begin $dropFullTextSql end;";
    }

    /**
     * Compile a drop spatial index command.
     */
    public function compileDropSpatialIndex(Blueprint $blueprint, Fluent $command): string
    {
        return $this->compileDropIndex($blueprint, $command);
    }

    /**
     * Compile a drop vector index command.
     */
    public function compileDropVectorIndex(Blueprint $blueprint, Fluent $command): string
    {
        return $this->compileDropIndex($blueprint, $command);
    }

    /**
     * Compile a comment command.
     */
    public function compileComment(Blueprint $blueprint, Fluent $command): ?string
    {
        $comment = $command->column->comment;
        if (is_null($comment)) {
            if (! $command->column->change || ! array_key_exists('comment', $command->column->getAttributes())) {
                return null;
            }

            $comment = "''";
        } else {
            $comment = $this->getDefaultValue($comment);
        }

        return sprintf('comment on column %s.%s is %s',
            $this->wrapTable($blueprint),
            $this->wrap($command->column->name),
            $comment
        );
    }

    /**
     * Compile a table comment command.
     */
    public function compileTableComment(Blueprint $blueprint, Fluent $command): string
    {
        return sprintf('comment on table %s is %s',
            $this->wrapTable($blueprint),
            $this->getDefaultValue($command->comment)
        );
    }

    /**
     * Compile a rename table command.
     */
    public function compileRename(Blueprint $blueprint, Fluent $command): string
    {
        $from = $this->wrapTable($blueprint);
        $to = $this->getLocalRenameTarget($blueprint, $command->to);

        return "alter table {$from} rename to ".parent::wrapTable($to);
    }

    /**
     * Get the unqualified target name for an Oracle table rename.
     */
    protected function getLocalRenameTarget(Blueprint $blueprint, string $target): string
    {
        $targetParts = explode('.', $target);

        if (count($targetParts) === 1) {
            return $target;
        }

        if (count($targetParts) !== 2 || in_array('', $targetParts, true)) {
            throw new InvalidArgumentException("Invalid Oracle table rename target [{$target}].");
        }

        [$targetSchema, $targetTable] = $targetParts;
        $sourceParts = explode('.', $blueprint->getTable());
        $sourceSchema = count($sourceParts) === 2
            ? $sourceParts[0]
            : $this->connection->getSchema();

        if (strcasecmp($sourceSchema, $targetSchema) !== 0) {
            throw new InvalidArgumentException(
                "Oracle cannot rename a table across schemas [{$sourceSchema}] and [{$targetSchema}]."
            );
        }

        return $targetTable;
    }

    /**
     * Compile a rename column command.
     */
    public function compileRenameColumn(Blueprint $blueprint, Fluent $command): array
    {
        $table = $this->wrapTable($blueprint);

        $rs = [];
        $rs[0] = 'alter table '.$table.' rename column '.$this->wrap($command->from).' to '.$this->wrap($command->to);

        return $rs;
    }

    /**
     * Compile a rename index command.
     */
    public function compileRenameIndex(Blueprint $blueprint, Fluent $command): string
    {
        return sprintf(
            'alter index %s rename to %s',
            $this->wrap($command->from),
            $this->wrap($command->to)
        );
    }

    /**
     * Create the column definition for a char type.
     */
    protected function typeChar(Fluent $column): string
    {
        return "char({$column->length})";
    }

    /**
     * Create the column definition for a string type.
     */
    protected function typeString(Fluent $column): string
    {
        return "varchar2({$column->length})";
    }

    /**
     * Create the column definition for a tiny text type.
     */
    protected function typeTinyText(Fluent $column): string
    {
        return 'varchar2(255)';
    }

    /**
     * Create column definition for a nvarchar type.
     */
    protected function typeNvarchar2(Fluent $column): string
    {
        return "nvarchar2({$column->length})";
    }

    /**
     * Create the column definition for a text type.
     */
    protected function typeText(Fluent $column): string
    {
        return 'clob';
    }

    /**
     * Create the column definition for a medium text type.
     */
    protected function typeMediumText(Fluent $column): string
    {
        return 'clob';
    }

    /**
     * Create the column definition for a long text type.
     */
    protected function typeLongText(Fluent $column): string
    {
        return 'clob';
    }

    /**
     * Create the column definition for a integer type.
     */
    protected function typeInteger(Fluent $column): string
    {
        $length = $column->length ?: 10;

        return "number({$length},0)";
    }

    /**
     * Create the column definition for a integer type.
     */
    protected function typeBigInteger(Fluent $column): string
    {
        $length = $column->length ?: 19;

        return "number({$length},0)";
    }

    /**
     * Create the column definition for a medium integer type.
     */
    protected function typeMediumInteger(Fluent $column): string
    {
        $length = $column->length ?: 7;

        return "number({$length},0)";
    }

    /**
     * Create the column definition for a small integer type.
     */
    protected function typeSmallInteger(Fluent $column): string
    {
        $length = $column->length ?: 5;

        return "number({$length},0)";
    }

    /**
     * Create the column definition for a tiny integer type.
     */
    protected function typeTinyInteger(Fluent $column): string
    {
        $length = $column->length ?: 3;

        return "number({$length},0)";
    }

    /**
     * Create the column definition for a float type.
     */
    protected function typeFloat(Fluent $column): string
    {
        if ($column->precision) {
            return "float({$column->precision})";
        }

        return 'float(126)';
    }

    /**
     * Create the column definition for a real type.
     */
    protected function typeReal(Fluent $column): string
    {
        return 'binary_float';
    }

    /**
     * Create the column definition for a double type.
     */
    protected function typeDouble(Fluent $column): string
    {
        return 'float(126)';
    }

    /**
     * Create the column definition for a decimal type.
     */
    protected function typeDecimal(Fluent $column): string
    {
        return "number({$column->total}, {$column->places})";
    }

    /**
     * Create the column definition for a boolean type.
     */
    protected function typeBoolean(Fluent $column): string
    {
        return 'char(1)';
    }

    /**
     * Create the column definition for a enum type.
     */
    protected function typeEnum(Fluent $column): string
    {
        $length = $column->length ?: 255;

        return "varchar2({$length})";
    }

    /**
     * Create the column definition for a year type.
     */
    protected function typeYear(Fluent $column): string
    {
        if ($column->useCurrent) {
            $column->default(new Expression('EXTRACT(YEAR FROM CURRENT_DATE)'));
        }

        return $this->typeInteger($column);
    }

    /**
     * Create the column definition for a date type.
     */
    protected function typeDate(Fluent $column): string
    {
        if ($column->useCurrent) {
            $column->default(new Expression('CURRENT_DATE'));
        }

        return 'date';
    }

    /**
     * Create the column definition for a date-time type.
     */
    protected function typeDateTime(Fluent $column): string
    {
        if ($column->useCurrent) {
            $column->default(new Expression('CURRENT_TIMESTAMP'));
        }

        return 'date';
    }

    /**
     * Create the column definition for a date-time type with timezone.
     */
    protected function typeDateTimeTz(Fluent $column): string
    {
        return $this->typeTimestampTz($column);
    }

    /**
     * Create the column definition for a time type.
     */
    protected function typeTime(Fluent $column): string
    {
        return 'date';
    }

    /**
     * Create the column definition for a timestamp type.
     */
    protected function typeTimestamp(Fluent $column): string
    {
        if ($column->useCurrent) {
            $column->default(new Expression('CURRENT_TIMESTAMP'));
        }

        return 'timestamp'.(is_null($column->precision) ? '' : "({$column->precision})");
    }

    /**
     * Create the column definition for a timestamp type with timezone.
     */
    protected function typeTimestampTz(Fluent $column): string
    {
        return $this->typeTimestamp($column).' with time zone';
    }

    /**
     * Create the column definition for a binary type.
     */
    protected function typeBinary(Fluent $column): string
    {
        return 'blob';
    }

    /**
     * Create the column definition for a uuid type.
     */
    protected function typeUuid(Fluent $column): string
    {
        return 'char(36)';
    }

    /**
     * Create the column definition for an IP address type.
     */
    protected function typeIpAddress(Fluent $column): string
    {
        return 'varchar(45)';
    }

    /**
     * Create the column definition for a MAC address type.
     */
    protected function typeMacAddress(Fluent $column): string
    {
        return 'varchar(17)';
    }

    /**
     * Create the column definition for a json type.
     */
    protected function typeJson(Fluent $column): string
    {
        return $this->connection->isVersionAboveOrEqual('21c') ? 'json' : 'clob';
    }

    /**
     * Create the column definition for a jsonb type.
     */
    protected function typeJsonb(Fluent $column): string
    {
        return $this->typeJson($column);
    }

    /**
     * Create the column definition for a spatial geometry type.
     *
     * Oracle stores every geometry in MDSYS.SDO_GEOMETRY: the subtype is not part of the column type,
     * and the SRID belongs to each value and to the spatial metadata written by compileSpatialIndex().
     */
    protected function typeGeometry(Fluent $column): string
    {
        return 'mdsys.sdo_geometry';
    }

    /**
     * Create the column definition for a spatial geography type.
     */
    protected function typeGeography(Fluent $column): string
    {
        return $this->typeGeometry($column);
    }

    /**
     * Create the column definition for a vector type.
     *
     * @throws LogicException
     */
    protected function typeVector(Fluent $column): string
    {
        if (! $this->connection->isVersionAboveOrEqual('23ai')) {
            throw new LogicException('The vector type requires Oracle 23ai or newer.');
        }

        return isset($column->dimensions) && $column->dimensions !== ''
            ? "vector({$column->dimensions})"
            : 'vector';
    }

    /**
     * Compile a spatial index key command.
     *
     * Oracle refuses a spatial index on a column without an entry in USER_SDO_GEOM_METADATA, so the
     * entry is written first.
     *
     * When the column is defined in the same blueprint, its SRID is known and the entry is replaced:
     * the column is new, and Oracle keeps an entry after DROP TABLE, so one left by an earlier table of
     * the same name would otherwise survive with its own SRID. When the index comes in a later migration,
     * the entry written with the column by compileSpatialMetadata() is kept as it is (SRID, bounds and
     * tolerance), and a Cartesian one without SRID is written only when there is none.
     *
     * @throws LogicException
     */
    public function compileSpatialIndex(Blueprint $blueprint, Fluent $command): string
    {
        if (count($command->columns) !== 1) {
            throw new LogicException('An Oracle spatial index covers exactly one column.');
        }

        $metadataTable = $this->spatialMetadataTable($blueprint);

        if ($metadataTable === null) {
            $owner = Str::upper($this->spatialTableReference($blueprint)[0]);

            throw new LogicException(
                "A spatial index on a table of schema {$owner} needs that schema's own USER_SDO_GEOM_METADATA, "
                .'which only its owner can write. Create the spatial index while connected as the owner.'
            );
        }

        $column = $command->columns[0];
        $definition = collect($blueprint->getColumns())->first(
            fn (Fluent $added) => $added->name === $column
        );
        $indexType = $this->connection->isVersionAboveOrEqual('12cR2') ? 'mdsys.spatial_index_v2' : 'mdsys.spatial_index';
        $createIndex = 'create index '.$this->wrap($command->index).' on '.$this->wrapTable($blueprint)
            .' ( '.$this->wrap($column).' ) indextype is '.$indexType;

        return "declare
            geodetic number := 0;
        begin
            {$this->spatialMetadata($metadataTable, $column, $definition?->srid, replace: $definition !== null)}
            execute immediate {$this->quoteString($createIndex)};
        end;";
    }

    /**
     * Compile the spatial metadata of a new spatial column.
     *
     * The SRID is declared with the column, so the column registers it in USER_SDO_GEOM_METADATA: a spatial
     * index added in a later migration then finds the right SRID instead of writing a Cartesian entry that
     * the column's values would contradict (ORA-13365). An existing entry is replaced, because Oracle keeps
     * entries after DROP TABLE and one left by an earlier table of the same name may carry another SRID.
     *
     * A column whose spatial index is in the same blueprint is registered by compileSpatialIndex() instead,
     * and a column of a table of another schema is not registered, since only that schema's owner can write
     * its metadata.
     */
    public function compileSpatialMetadata(Blueprint $blueprint, Fluent $command): ?string
    {
        $column = $command->column;

        if (! in_array($column->type, ['geometry', 'geography'], true) || $column->change) {
            return null;
        }

        $indexedHere = collect($blueprint->getCommands())->contains(
            fn (Fluent $other) => $other->name === 'spatialIndex' && in_array($column->name, (array) $other->columns, true)
        );
        $metadataTable = $indexedHere ? null : $this->spatialMetadataTable($blueprint);

        if ($metadataTable === null) {
            return null;
        }

        return "declare
            geodetic number := 0;
        begin
            {$this->spatialMetadata($metadataTable, $column->name, $column->srid, replace: true)}
        end;";
    }

    /**
     * Get the table name that keys the blueprint's table in USER_SDO_GEOM_METADATA.
     *
     * The key is the bare table name, without its owner: the owner is implied by the USER_ view. Only the
     * owner can write that view (ALL_SDO_GEOM_METADATA takes no inserts), so null is returned when the
     * table, through an owner-qualified name or `prefix_schema`, belongs to another schema.
     */
    protected function spatialMetadataTable(Blueprint $blueprint): ?string
    {
        [$owner, $table] = $this->spatialTableReference($blueprint);

        if (Str::upper($owner) !== Str::upper((string) $this->connection->getConfig('username'))) {
            return null;
        }

        return Str::upper($this->connection->getTablePrefix().$table);
    }

    /**
     * Get the owner and the bare name of the blueprint's table.
     *
     * An explicit owner or `prefix_schema` takes precedence. Otherwise Oracle resolves the table
     * against the write session's current schema. Use the tracked schema when pretending.
     *
     * @return array{0: string, 1: string}
     */
    protected function spatialTableReference(Blueprint $blueprint): array
    {
        $reference = $blueprint->getTable();
        [$owner, $table] = $this->connection->getSchemaBuilder()->parseSchemaAndTable($reference);

        if (! str_contains($reference, '.')) {
            // Another connection can switch the same cached OCI8 session.
            $owner = $this->connection->getSchemaPrefix() !== '' || $this->connection->pretending()
                ? $this->connection->getSchema()
                : $this->connection->scalar("select sys_context('USERENV', 'CURRENT_SCHEMA') from dual", [], false);
        }

        return [(string) $owner, $table];
    }

    /**
     * Get the PL/SQL statements that write a column's entry in USER_SDO_GEOM_METADATA.
     *
     * They run inside a block that declares `geodetic number := 0`. A geodetic SRID gets longitude/latitude
     * bounds with a tolerance in metres, any other SRID or none gets Cartesian bounds. With $replace the
     * entry is deleted and written again, otherwise it is written only when there is none.
     */
    protected function spatialMetadata(string $metadataTable, string $column, mixed $srid, bool $replace): string
    {
        $srid = (int) $srid > 0 ? (int) $srid : null;
        $metadataTable = $this->getDefaultValue($metadataTable);
        $metadataColumn = $this->getDefaultValue(Str::upper($column));
        $sridValue = $srid ?? 'null';
        $geodeticProbe = $srid === null
            ? ''
            : "select count(*) into geodetic from mdsys.cs_srs where srid = {$srid} and wktext like 'GEOGCS%';";
        $diminfo = "case when geodetic > 0
                    then mdsys.sdo_dim_array(mdsys.sdo_dim_element('LONG', -180, 180, 0.05), mdsys.sdo_dim_element('LAT', -90, 90, 0.05))
                    else mdsys.sdo_dim_array(mdsys.sdo_dim_element('X', -1000000000, 1000000000, 0.005), mdsys.sdo_dim_element('Y', -1000000000, 1000000000, 0.005))
                end";

        $metadata = $replace
            ? "delete from mdsys.user_sdo_geom_metadata where table_name = {$metadataTable} and column_name = {$metadataColumn};
            insert into mdsys.user_sdo_geom_metadata (table_name, column_name, diminfo, srid) values (
                {$metadataTable},
                {$metadataColumn},
                {$diminfo},
                {$sridValue}
            );"
            : "insert into mdsys.user_sdo_geom_metadata (table_name, column_name, diminfo, srid)
            select {$metadataTable}, {$metadataColumn}, {$diminfo}, {$sridValue}
            from dual
            where not exists (
                select 1 from mdsys.user_sdo_geom_metadata
                where table_name = {$metadataTable} and column_name = {$metadataColumn}
            );";

        return "{$geodeticProbe}
            {$metadata}";
    }

    /**
     * Compile a vector index key command.
     *
     * An IVF index (neighbor partitions), which needs no vector memory pool, on cosine distance as
     * Laravel's vector queries use.
     *
     * @throws LogicException
     */
    public function compileVectorIndex(Blueprint $blueprint, Fluent $command): string
    {
        if (! $this->connection->isVersionAboveOrEqual('23ai')) {
            throw new LogicException('Vector indexes require Oracle 23ai or newer.');
        }

        return 'create vector index '.$this->wrap($command->index).' on '.$this->wrapTable($blueprint)
            .' ( '.$this->columnize($command->columns).' ) organization neighbor partitions distance cosine';
    }

    /**
     * Get the SQL for a nullable column modifier.
     */
    protected function modifyNullable(Blueprint $blueprint, Fluent $column, ?bool $currentNullable = null): string
    {
        // identity columns are implicitly NOT NULL
        if ($column->generatedAs) {
            return '';
        }

        // check if field is declared as enum
        $enum = '';
        if (count((array) $column->allowed)) {
            $columnName = $this->wrapValue($column->name);
            $allowed = implode(', ', array_map(
                fn ($value) => $this->getDefaultValue($value),
                $column->allowed
            ));
            $enum = " check ({$columnName} in ({$allowed}))";
        }

        // If we have the current nullable state (from a change operation), only include
        // NULL/NOT NULL when the state is changing. Omitting nullable() means NOT NULL,
        // consistent with Laravel's column change semantics. Comparing the desired and
        // current states prevents redundant clauses from causing ORA-01451 errors.
        if ($currentNullable !== null) {
            $desiredNullable = (bool) $column->nullable;

            if ($desiredNullable === $currentNullable) {
                $null = '';
            } else {
                $null = $desiredNullable ? ' null' : ' not null';
            }
        } else {
            // For create/add operations, always include the constraint
            $null = $column->nullable ? ' null' : ' not null';
        }

        $null .= $enum;

        if ($column->change && array_key_exists('default', $column->getAttributes()) && is_null($column->default)) {
            return ' default null'.$null;
        }

        if (! is_null($column->default)) {
            return ' default '.$this->getDefaultValue($column->default).$null;
        }

        return $null;
    }

    /**
     * Get the SQL for a default column modifier.
     */
    protected function modifyDefault(Blueprint $blueprint, Fluent $column): string
    {
        // implemented @modifyNullable
        return '';
    }

    /**
     * Get the SQL for a JSON check constraint.
     */
    protected function modifyJson(Blueprint $blueprint, Fluent $column): ?string
    {
        if (
            in_array($column->type, ['json', 'jsonb'], true)
            && $this->connection->isVersionAboveOrEqual('12c')
            && ! $this->connection->isVersionAboveOrEqual('21c')
        ) {
            return ' check ('.$this->wrap($column).' is json)';
        }

        return null;
    }

    /**
     * Get the SQL for an auto-increment column modifier.
     */
    protected function modifyIncrement(Blueprint $blueprint, Fluent $column): ?string
    {
        if (in_array($column->type, $this->serials) && $column->autoIncrement) {
            $blueprint->primary($column->name);
        }

        return null;
    }

    /**
     * Get the SQL for a generated virtual column modifier.
     *
     * @throws LogicException
     */
    protected function modifyVirtualAs(Blueprint $blueprint, Fluent $column): ?string
    {
        if ($column->change) {
            if (array_key_exists('virtualAs', $column->getAttributes())) {
                throw new LogicException('This database driver does not support modifying generated columns.');
            }

            return null;
        }

        if (! is_null($column->virtualAs)) {
            return " generated always as ({$this->getValue($column->virtualAs)}) virtual";
        }

        return null;
    }

    /**
     * Get the SQL for a stored generated column modifier.
     *
     * @throws LogicException
     * @throws InvalidArgumentException
     */
    protected function modifyStoredAs(Blueprint $blueprint, Fluent $column): ?string
    {
        if ($column->change) {
            if (array_key_exists('storedAs', $column->getAttributes())) {
                throw new LogicException('This database driver does not support modifying generated columns.');
            }

            return null;
        }

        if (is_null($column->storedAs)) {
            return null;
        }

        if (! is_null($column->virtualAs)) {
            throw new InvalidArgumentException('A column cannot use both virtualAs() and storedAs().');
        }

        if (! $this->connection->isVersionAboveOrEqual('26ai')) {
            throw new LogicException('Stored generated columns require Oracle 26ai or newer.');
        }

        return " generated always as ({$this->getValue($column->storedAs)}) materialized";
    }

    /**
     * Wrap a single string in keyword identifiers.
     *
     * @param  string  $value
     */
    protected function wrapValue($value): string
    {
        $value = Str::upper($value);

        return parent::wrapValue($value);
    }

    /**
     * Compile a change column command into a series of SQL statements.
     */
    public function compileChange(Blueprint $blueprint, Fluent $command): array|string
    {
        $columns = [];

        $column = $command->column;

        // Get the current nullable state of the column to avoid redundant NULL/NOT NULL
        // clauses, which can cause ORA-01451 errors.
        $currentNullable = $this->getCurrentColumnNullable($blueprint, $column->name);

        $changes = [$this->getType($column).$this->modifyCollate($blueprint, $column)];

        foreach ($this->modifiers as $modifier) {
            if ($modifier === 'Collate') {
                continue;
            }

            if (method_exists($this, $method = "modify{$modifier}")) {
                // Pass current nullable state to modifyNullable for change operations
                if ($modifier === 'Nullable' && $currentNullable !== null) {
                    $constraints = (array) $this->{$method}($blueprint, $column, $currentNullable);
                } else {
                    $constraints = (array) $this->{$method}($blueprint, $column);
                }

                foreach ($constraints as $constraint) {
                    $changes[] = $constraint;
                }
            }
        }

        $columns[] = 'modify '.$this->wrap($column).' '.implode(' ', array_filter(array_map('trim', $changes)));

        $sql = 'alter table '.$this->wrapTable($blueprint).' '.implode(' ', $columns);

        if (! is_null($column->invisible)) {
            if (! $this->connection->isVersionAboveOrEqual('12c')) {
                throw new LogicException('Invisible columns require Oracle 12c or newer.');
            }

            $visibility = $column->invisible ? 'invisible' : 'visible';

            return [
                $sql,
                'alter table '.$this->wrapTable($blueprint).' modify '.$this->wrap($column).' '.$visibility,
            ];
        }

        return $sql;
    }

    /**
     * Get the SQL for a collation column modifier.
     */
    protected function modifyCollate(Blueprint $blueprint, Fluent $column): ?string
    {
        if (! is_null($column->collation)) {
            return ' collate '.$this->wrapValue($column->collation);
        }

        return null;
    }

    /**
     * Get the SQL for an invisible column modifier.
     */
    protected function modifyInvisible(Blueprint $blueprint, Fluent $column): ?string
    {
        if (! $column->invisible) {
            return null;
        }

        if (! $this->connection->isVersionAboveOrEqual('12c')) {
            throw new LogicException('Invisible columns require Oracle 12c or newer.');
        }

        // Oracle does not allow visibility changes to be combined with other
        // column modifications, so compileChange handles this separately.
        return $column->change ? null : ' invisible';
    }

    /**
     * Get the current nullable state of a column from the database.
     *
     * @return bool|null Returns true if nullable, false if not nullable, null if column doesn't exist
     */
    protected function getCurrentColumnNullable(Blueprint $blueprint, string $columnName): ?bool
    {
        // Check if connection is available and has the selectOne method
        if (! isset($this->connection) || ! $this->connection) {
            return null;
        }

        // Check if connection has selectOne method (might be mocked)
        if (! method_exists($this->connection, 'selectOne')) {
            return null;
        }

        try {
            $table = $blueprint->getTable();
            $schema = $this->connection->getSchema();

            // Parse schema and table if table contains schema prefix
            if (str_contains($table, '.')) {
                [$schema, $table] = explode('.', $table, 2);
            }

            // Apply table prefix if configured
            $table = $this->connection->getTablePrefix().$table;

            // Query all_tab_cols to get the current nullable state
            $sql = sprintf(
                "SELECT decode(nullable, 'Y', 1, 0) as nullable
                 FROM all_tab_cols
                 WHERE upper(owner) = upper(%s)
                   AND upper(table_name) = upper(%s)
                   AND upper(column_name) = upper(%s)",
                $this->quoteString($schema),
                $this->quoteString($table),
                $this->quoteString($columnName)
            );

            $result = $this->connection->selectOne($sql);

            if ($result && isset($result->nullable)) {
                return (bool) $result->nullable;
            }

            return null;
        } catch (\Exception $e) {
            // If we can't query the current state, return null to fall back to default behavior
            return null;
        }
    }

    /**
     * Compile the query to determine the indexes.
     *
     * @param  string  $schema
     * @param  string  $table
     */
    public function compileIndexes($schema, $table): string
    {
        return sprintf(
            'with table_indexes as ('
            .'select owner, index_name, table_owner, table_name, index_type, uniqueness, '
            .'count(*) over (partition by index_name) as same_name_count from all_indexes '
            .'where table_owner = upper(%s) and table_name = upper(%s)) '
            .'select i.index_owner, i.index_name as name, i.column_name as columns, '
            .'e.column_expression as expression, i.descend as direction, '
            ."a.index_type as type, decode(a.uniqueness, 'UNIQUE', 1, 0) as \"unique\", "
            ."decode(c.constraint_type, 'P', 1, 0) as \"primary\" "
            .'from table_indexes a join all_ind_columns i '
            .'on i.index_owner = a.owner and i.index_name = a.index_name '
            .'and i.table_owner = a.table_owner and i.table_name = a.table_name '
            .'left join all_ind_expressions e '
            .'on e.index_owner = i.index_owner and e.index_name = i.index_name '
            .'and e.table_owner = i.table_owner and e.table_name = i.table_name '
            .'and e.column_position = i.column_position '
            .'left join (select owner, table_name, index_owner, index_name, constraint_type '
            ."from user_constraints where constraint_type = 'P' "
            .'union all select owner, table_name, index_owner, index_name, constraint_type '
            ."from all_constraints where constraint_type = 'P' and owner <> user) c "
            .'on c.owner = a.table_owner and c.table_name = a.table_name and c.index_name = a.index_name '
            .'and (c.index_owner = a.owner or (c.index_owner is null and a.same_name_count = 1)) '
            ."where a.index_type <> 'LOB' order by i.index_owner, i.index_name, i.column_position",
            $this->quoteString($schema),
            $this->quoteString($table)
        );
    }

    /**
     * Compile the command to enable foreign key constraints.
     */
    public function compileEnableForeignKeyConstraints(string $owner): string
    {
        return $this->compileForeignKeyConstraints($owner, 'enable');
    }

    /**
     * Compile the command to disable foreign key constraints.
     */
    public function compileDisableForeignKeyConstraints(string $owner): string
    {
        return $this->compileForeignKeyConstraints($owner, 'disable');
    }

    /**
     * Compile foreign key constraints with enable or disable action.
     */
    public function compileForeignKeyConstraints(string $owner, string $action): string
    {
        $action = strtolower($action);

        if (! in_array($action, ['enable', 'disable'], true)) {
            throw new InvalidArgumentException("Unsupported foreign key constraint action [{$action}].");
        }

        $owner = $this->quoteString(str_replace("'", "''", $owner));

        return 'begin
            for s in (
                SELECT \'alter table "\' || replace(fk.owner, \'"\', \'""\') || \'"."\' || replace(fk.table_name, \'"\', \'""\') || \'" '.$action.' constraint "\' || replace(fk.constraint_name, \'"\', \'""\') || \'"\' as statement
                FROM all_constraints fk
                WHERE fk.constraint_type = \'R\'
                  AND upper(fk.owner) = upper('.$owner.')
                ORDER BY fk.table_name, fk.constraint_name
                )
                loop
                    execute immediate s.statement;
                end loop;
        end;';
    }

    /**
     * Compile the query to determine the tables.
     *
     * @param  string|string[]|null  $schema
     */
    public function compileTables($schema): string
    {
        // USER_SEGMENTS only exposes the logged-in user's storage. Keep its
        // joins owner-scoped so other schemas cannot inherit those sizes.
        $tableOwnerWhere = $this->compileOwnerWhereClause($schema, 't.owner');
        $segmentOwnerWhere = $this->compileOwnerWhereClause($schema, 'table_owner');
        $collation = $this->connection->isVersionAboveOrEqual('12cR2')
            ? 'lower(t.default_collation)'
            : 'null';

        return 'select lower(t.table_name) as "name",
                lower(t.owner) as "schema",
                segments.bytes as "size",
                c.comments as "comment",
                '.$collation.' as "collation"
            from all_tables t
                join all_tab_comments c
                    on c.owner = t.owner
                    and c.table_name = t.table_name
                    and c.table_type = \'TABLE\'
                left join (
                    select table_owner as owner, table_name, sum(bytes) as bytes
                    from (
                        select st.owner as table_owner, st.table_name, s.bytes
                        from user_segments s
                        join all_tables st
                            on st.owner = user
                            and st.table_name = s.segment_name
                        where s.segment_type in (\'TABLE\', \'TABLE PARTITION\', \'TABLE SUBPARTITION\')
                        union all
                        select i.table_owner, i.table_name, s.bytes
                        from user_segments s
                        join all_indexes i
                            on i.owner = user
                            and i.index_name = s.segment_name
                        where s.segment_type in (\'INDEX\', \'INDEX PARTITION\', \'INDEX SUBPARTITION\')
                            and i.index_type != \'LOB\'
                        union all
                        select l.owner as table_owner, l.table_name, s.bytes
                        from user_segments s
                        join all_lobs l
                            on l.owner = user
                            and (l.segment_name = s.segment_name or l.index_name = s.segment_name)
                        where s.segment_type in (\'LOBSEGMENT\', \'LOBINDEX\', \'LOB PARTITION\', \'LOB SUBPARTITION\')
                    ) table_segments
                    where '.$segmentOwnerWhere.'
                    group by table_owner, table_name
                ) segments
                    on segments.owner = t.owner
                    and segments.table_name = t.table_name
            where '.$tableOwnerWhere.'
            order by t.owner, t.table_name';
    }

    /**
     * Get the SQL for an identity column modifier.
     *
     * @return string|list<string>|null
     */
    protected function modifyGeneratedAs(Blueprint $blueprint, Fluent $column)
    {
        $sql = null;

        if (! is_null($column->generatedAs)) {
            $options = [];

            if (! is_bool($column->generatedAs) && ! empty($column->generatedAs)) {
                $options[] = $column->generatedAs;
            }

            if ($value = $column->get('startingValue', $column->get('from'))) {
                $options[] = "start with {$value}";
            }

            $sql = sprintf(
                ' generated %s as identity%s',
                $column->always ? 'always' : ('by default'.($column->onNull ? ' on null' : '')),
                $options === [] ? '' : ' ('.implode(' ', $options).')'
            );
        }

        return $sql;
    }
}
