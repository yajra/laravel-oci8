<?php

namespace Yajra\Oci8\Schema;

use Closure;
use Illuminate\Database\Schema\Builder;
use InvalidArgumentException;
use Yajra\Oci8\Oci8Connection;

/**
 * @property Oci8Connection $connection
 * @property OracleGrammar $grammar
 */
class OracleBuilder extends Builder
{
    public OracleAutoIncrementHelper $helper;

    /**
     * @var OraclePreferences
     */
    public $ctxDdlPreferences;

    public function __construct(Oci8Connection $connection)
    {
        parent::__construct($connection);
        $this->helper = new OracleAutoIncrementHelper($connection);
        $this->ctxDdlPreferences = new OraclePreferences($connection);
    }

    public static function databaseUser(string $name, int $maxLength = 128): string
    {
        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_$#]*$/D', $name)) {
            throw new InvalidArgumentException('Invalid Oracle user name.');
        }

        if (strlen($name) > $maxLength) {
            throw new InvalidArgumentException("Oracle user $name exceeds the $maxLength-byte limit. For parallel tests, shorten the provisioning username to leave room for _test_<token>.");
        }

        return strtoupper($name);
    }

    public static function databasePassword(string $name, #[\SensitiveParameter] string $secret): string
    {
        if ($secret === '') {
            throw new InvalidArgumentException('Creating Oracle users requires a connection password.');
        }

        return 'Ora9_'.substr(hash_hmac('sha256', self::databaseUser($name), $secret), 0, 25);
    }

    public function createDatabase($name): bool
    {
        $user = self::databaseUser($name, $this->connection->getMaxLength());
        $password = self::databasePassword($user, (string) $this->connection->getConfig('password'));

        if ($this->connection->pretending()) {
            return $this->connection->statement("CREATE USER \"$user\" IDENTIFIED BY ********");
        }

        // Keep the password out of Laravel's query log and query events.
        try {
            $this->connection->getPdo()->exec("CREATE USER \"$user\" IDENTIFIED BY \"$password\"");
        } catch (\PDOException) {
            // The driver includes the password-bearing SQL in its exception.
            throw new \RuntimeException("Failed to create Oracle user $user.");
        }

        try {
            return $this->connection->statement(
                'GRANT CREATE SESSION, CREATE TABLE, CREATE VIEW, CREATE SEQUENCE, '.
                'CREATE TRIGGER, CREATE PROCEDURE, CREATE TYPE, UNLIMITED TABLESPACE TO "'.$user.'"'
            );
        } catch (\Throwable $exception) {
            $this->dropDatabaseIfExists($user);

            throw $exception;
        }
    }

    public function dropDatabaseIfExists($name): bool
    {
        $user = self::databaseUser($name, $this->connection->getMaxLength());

        // Only suppress ORA-01918 (user does not exist).
        return $this->connection->statement(<<<SQL
            BEGIN
                EXECUTE IMMEDIATE 'DROP USER "$user" CASCADE';
            EXCEPTION
                WHEN OTHERS THEN
                    IF SQLCODE != -1918 THEN RAISE; END IF;
            END;
            SQL);
    }

    /**
     * Create a new table on the schema.
     *
     * @param  string  $table
     */
    public function create($table, Closure $callback): void
    {
        $blueprint = $this->createBlueprint($table);

        $blueprint->create();

        $callback($blueprint);

        $this->ctxDdlPreferences->createPreferences($blueprint);

        $this->build($blueprint);

        $this->helper->createAutoIncrementObjects($blueprint, $table);
    }

    /**
     * Create a new command set with a Closure.
     *
     * @param  string  $table
     */
    protected function createBlueprint($table, ?Closure $callback = null): OracleBlueprint
    {
        return new OracleBlueprint($this->connection, $table, $callback);
    }

    /**
     * Changes an existing table on the schema.
     *
     * @param  string  $table
     */
    public function table($table, Closure $callback): void
    {
        $blueprint = $this->createBlueprint($table);

        $callback($blueprint);

        foreach ($blueprint->getCommands() as $command) {
            if ($command->get('name') == 'drop') {
                $this->helper->dropAutoIncrementObjects($table);
            }
        }

        $this->build($blueprint);
    }

    /**
     * Drop a table from the schema.
     *
     * @param  string  $table
     */
    public function drop($table): void
    {
        $this->helper->dropAutoIncrementObjects($table);
        if ($this->ctxDdlPreferences->checkIfCtxsysIsEnabled()) {
            $this->ctxDdlPreferences->dropPreferencesByTable($table);
        }
        parent::drop($table);
    }

    /**
     * Drop all tables from the database.
     */
    public function dropAllTables(): void
    {
        if ($this->ctxDdlPreferences->checkIfCtxsysIsEnabled()) {
            $this->ctxDdlPreferences->dropAllPreferences();
        }

        $this->connection->statement($this->grammar->compileDropAllTables());
    }

    /**
     * Drop all views from the database.
     */
    public function dropAllViews(): void
    {
        $this->connection->statement($this->grammar->compileDropAllViews());
    }

    /**
     * Drop all types from the database.
     */
    public function dropAllTypes(): void
    {
        $this->connection->statement($this->grammar->compileDropAllTypes());
    }

    /**
     * Indicate that the table should be dropped if it exists.
     *
     * @param  string  $table
     */
    public function dropIfExists($table): void
    {
        $this->helper->dropAutoIncrementObjects($table);
        if ($this->ctxDdlPreferences->checkIfCtxsysIsEnabled()) {
            $this->ctxDdlPreferences->dropPreferencesByTable($table);
        }
        parent::dropIfExists($table);
    }

    /**
     * Get the column listing for a given table.
     *
     * @param  string  $table
     */
    public function getColumnListing($table): array
    {
        $database = $this->connection->getConfig('username');
        $table = $this->connection->getTablePrefix().$table;
        /** @var Grammars\OracleGrammar $grammar */
        $grammar = $this->grammar;
        $results = $this->connection->select($grammar->compileColumnExists($database, $table));

        return $this->connection->getPostProcessor()->processColumnListing($results);
    }

    /**
     * Get the columns for a given table.
     *
     * @param  string  $table
     */
    public function getColumns($table): array
    {
        [$schema, $table] = $this->parseSchemaAndTable($table);

        $table = $this->connection->getTablePrefix().$table;

        return $this->connection->getPostProcessor()->processColumns(
            $this->connection->selectFromWriteConnection(
                $this->grammar->compileColumnsWithBindings(),
                [$table, $schema]
            )
        );
    }

    /**
     * Parse the database object reference and extract the schema and table.
     *
     * @param  string  $reference
     * @param  string|bool|null  $withDefaultSchema
     */
    public function parseSchemaAndTable($reference, $withDefaultSchema = null): array
    {
        $parts = explode('.', $reference);

        // We will use the default schema unless the schema has been specified in the
        // query. If the schema has been specified in the query then we can use it
        // instead of a default schema configured in the connection search path.
        $schema = $this->connection->getConfig('username');

        if (count($parts) === 2) {
            $schema = $parts[0];
            array_shift($parts);
        }

        return [$schema, $parts[0]];
    }

    /**
     * Get the indexes for a given table.
     *
     * @param  string  $table
     */
    public function getIndexes($table): array
    {
        [$schema, $table] = $this->parseSchemaAndTable($table);

        $table = $this->connection->getTablePrefix().$table;

        return $this->connection->getPostProcessor()->processIndexes(
            $this->connection->selectFromWriteConnection(
                $this->grammar->compileIndexes($schema, $table)
            )
        );
    }

    /**
     * Disable foreign key constraints.
     */
    public function disableForeignKeyConstraints(): bool
    {
        return $this->connection->statement(
            $this->grammar->compileDisableForeignKeyConstraints($this->connection->getConfig('username'))
        );
    }

    /**
     * Enable foreign key constraints.
     */
    public function enableForeignKeyConstraints(): bool
    {
        return $this->connection->statement(
            $this->grammar->compileEnableForeignKeyConstraints($this->connection->getConfig('username'))
        );
    }

    /**
     * Get the tables that belong to the database.
     */
    public function getTables($schema = null): array
    {
        return $this->connection->getPostProcessor()->processTables(
            $this->connection->selectFromWriteConnection(
                $this->grammar->compileTables($schema ?? $this->connection->getConfig('username'))
            )
        );
    }

    /**
     * Get the current schema for the connection.
     *
     * @return list<string>
     */
    public function getCurrentSchemaListing(): array
    {
        return [$this->connection->getSchema()];
    }
}
