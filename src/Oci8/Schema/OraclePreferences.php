<?php

namespace Yajra\Oci8\Schema;

use Illuminate\Database\Schema\Blueprint;
use Yajra\Oci8\Oci8Connection;

/**
 * @see https://docs.oracle.com/en/database/oracle/oracle-database/19/ccref/CTX_DDL-package.html#GUID-0F7C39E8-E44A-421C-B40D-3B3578B507E9
 */
class OraclePreferences
{
    /**
     * Oracle Text refuses a preference name over 30 characters (DRG-10706), on every version.
     */
    public const MAX_PREFERENCE_NAME_LENGTH = 30;

    protected array $columns = [];

    protected array $preferenceName = [];

    public function __construct(protected Oci8Connection $connection) {}

    /**
     * Create a preferences values to use in index fullText.
     */
    public function createPreferences(Blueprint $blueprint): void
    {
        $this->setPreferenceFullText($blueprint);

        $sql = $this->generateSqlCreatePreferences();

        if (! empty($sql)) {
            $this->connection->statement(
                "BEGIN $sql END;"
            );
        }
    }

    /**
     * Generate script sql to create preferences.
     */
    protected function generateSqlCreatePreferences(
        ?string $objectNameOracle = 'MULTI_COLUMN_DATASTORE',
        ?string $attributeNameOracle = 'COLUMNS'
    ): string {
        $ctxDdlCreatePreferences = [];

        foreach ($this->columns as $key => $columns) {
            $preferenceName = $this->preferenceName[$key];
            $formattedColumns = $this->formatMultipleCtxColumns($columns);

            $ctxDdlCreatePreferences[] = "ctx_ddl.create_preference('{$preferenceName}', '{$objectNameOracle}');
                ctx_ddl.set_attribute('{$preferenceName}', '{$attributeNameOracle}', '{$formattedColumns}');";
        }

        return implode(' ', $ctxDdlCreatePreferences);
    }

    /**
     * Set columns and preference name to class attributes.
     */
    public function setPreferenceFullText(Blueprint $blueprint): void
    {
        $this->columns = [];
        $this->preferenceName = [];

        foreach ($blueprint->getCommands() as $value) {
            if ($value['name'] === 'fulltext' && count($value['columns']) > 1) {
                $this->columns[] = $value['columns'];
                $this->preferenceName[] = static::preferenceName($value['index']);
            }
        }
    }

    /**
     * The name of the preference of a multi-column full-text index.
     *
     * `<index>_preference` while it fits Oracle Text's 30 characters, so existing preferences keep their
     * name. A longer one keeps the first characters of the index and adds a hash of the whole index name,
     * so two long indexes sharing a prefix still get distinct preferences. The hash is taken on the upper-
     * cased name: the index is created quoted in upper case, and dropping reads it back from the dictionary.
     */
    public static function preferenceName(string $indexName): string
    {
        $name = $indexName.'_preference';

        if (strlen($name) <= self::MAX_PREFERENCE_NAME_LENGTH) {
            return $name;
        }

        $hash = hash('crc32b', strtoupper($indexName));
        $prefixLength = self::MAX_PREFERENCE_NAME_LENGTH - strlen('_preference') - strlen($hash) - 1;

        return substr($indexName, 0, $prefixLength).'_'.$hash.'_preference';
    }

    /**
     * Format with "implode" function columns to use in preferences.
     */
    protected function formatMultipleCtxColumns(array $columns): string
    {
        return implode(', ', array_map(
            fn ($column) => $this->connection->getSchemaGrammar()->wrap($column),
            $columns
        ));
    }

    /**
     * Drop preferences by specified table.
     *
     * The preference of a multi-column index is named after the index without its `_<n>` suffix (see
     * preferenceName()), so the names are derived from the Oracle Text indexes of the table, and only those
     * that exist in CTX_USER_PREFERENCES are dropped: a CONTEXT index created without a preference (by
     * hand, or by a single-column fullText()) has none, and dropping a missing one fails. With no
     * preference to drop, CTX_DDL is never called, so the table can be dropped by a user without
     * the CTXAPP role.
     */
    public function dropPreferencesByTable(string $table): void
    {
        $indexes = $this->connection->selectFromWriteConnection(
            "select distinct substr(idx_name, 1, instr(idx_name, '_', -1, 1) - 1) as base from ctxsys.ctx_user_indexes where idx_table = ?",
            [strtoupper($table)]
        );

        $names = array_values(array_unique(array_map(
            fn ($index) => strtoupper(static::preferenceName((string) $index->base)),
            array_filter($indexes, fn ($index) => (string) ($index->base ?? '') !== '')
        )));

        if ($names === []) {
            return;
        }

        $existing = $this->connection->selectFromWriteConnection(
            'select pre_name from ctx_user_preferences where pre_name in ('.implode(', ', array_fill(0, count($names), '?')).')',
            $names
        );

        foreach ($existing as $preference) {
            $this->connection->statement('BEGIN ctx_ddl.drop_preference(?); END;', [$preference->pre_name]);
        }
    }

    /**
     * Drop all user preferences.
     */
    public function dropAllPreferences(): void
    {
        $sqlDropAllPreferences = "BEGIN
                FOR c IN (SELECT pre_name FROM ctx_user_preferences) LOOP
                    EXECUTE IMMEDIATE 'BEGIN ctx_ddl.drop_preference(:pre_name); END;'
                    USING c.pre_name;
                END LOOP;
            END;";

        $this->connection->statement($sqlDropAllPreferences);
    }

    /**
     * Check if CTXSYS is enabled.
     */
    public function checkIfCtxsysIsEnabled(): bool
    {
        $results = $this->connection->select("SELECT USERNAME FROM all_users WHERE username = 'CTXSYS'");

        if (empty($results)) {
            return false;
        }

        return true;
    }
}
