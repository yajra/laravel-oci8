<?php

namespace Yajra\Oci8\Schema;

use Closure;
use Illuminate\Database\Schema\Blueprint;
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
    protected function createBlueprint($table, ?Closure $callback = null): Blueprint
    {
        if (isset($this->resolver)) {
            return parent::createBlueprint($table, $callback);
        }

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

        $this->ctxDdlPreferences->createPreferences($blueprint);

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

        $this->connection->statement($this->grammar->compileDropAllTables($this->connection->getSchema()));
    }

    /**
     * Drop all views from the database.
     */
    public function dropAllViews(): void
    {
        $this->connection->statement($this->grammar->compileDropAllViews($this->connection->getSchema()));
    }

    /**
     * Drop all types from the database.
     */
    public function dropAllTypes(): void
    {
        $this->connection->statement($this->grammar->compileDropAllTypes($this->connection->getSchema()));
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
        [$schema, $table] = $this->parseSchemaAndTable($table);

        $table = $this->connection->getTablePrefix().$table;
        /** @var Grammars\OracleGrammar $grammar */
        $grammar = $this->grammar;
        $results = $this->connection->select($grammar->compileColumnExists($schema, $table));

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

        if (count($parts) > 2) {
            throw new InvalidArgumentException(
                "Using three-part references is not supported, you may use `Schema::connection('{$parts[0]}')` instead."
            );
        }

        // Use the connection's effective schema unless the object reference includes
        // an explicit owner.
        $schema = $this->connection->getSchema();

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
            $this->grammar->compileDisableForeignKeyConstraints($this->connection->getSchema())
        );
    }

    /**
     * Enable foreign key constraints.
     */
    public function enableForeignKeyConstraints(): bool
    {
        return $this->connection->statement(
            $this->grammar->compileEnableForeignKeyConstraints($this->connection->getSchema())
        );
    }

    /**
     * Get the tables that belong to the database.
     */
    public function getTables($schema = null): array
    {
        return $this->connection->getPostProcessor()->processTables(
            $this->connection->selectFromWriteConnection(
                $this->grammar->compileTables($schema ?? $this->connection->getSchema())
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
