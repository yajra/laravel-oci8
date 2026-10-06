<?php

namespace Yajra\Oci8\Tests\Database;

use Illuminate\Database\Schema\Blueprint;
use Mockery as m;
use PHPUnit\Framework\TestCase;
use Yajra\Oci8\Oci8Connection as Connection;
use Yajra\Oci8\Schema\Grammars\OracleGrammar;
use Yajra\Oci8\Schema\OracleBuilder;
use Yajra\Oci8\Schema\OraclePreferences;

class OraclePreferencesTest extends TestCase
{
    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        m::close();
    }

    public function test_create_preferences_with_single_full_text()
    {
        $connection = $this->getConnection();
        $oraclePreferences = new OraclePreferences($connection);

        $connection->shouldReceive('statement')
            ->andReturnUsing(function () {
                $this->assertTrue(false, 'A single full-text column cannot create preferences.');
            });

        $blueprint = new Blueprint($connection, 'users');
        $blueprint->fullText('name', 'name_search_full_text');

        $oraclePreferences->createPreferences($blueprint);

        $this->assertTrue(true);
    }

    public function test_create_preferences_with_multiple_full_text()
    {
        $connection = $this->getConnection();
        $oraclePreferences = new OraclePreferences($connection);

        $expected = "BEGIN ctx_ddl.create_preference('name_preference', 'MULTI_COLUMN_DATASTORE');
                ctx_ddl.set_attribute('name_preference', 'COLUMNS', '\"FIRSTNAME\", \"LASTNAME\"'); END;";

        $connection->shouldReceive('statement')
            ->once()
            ->andReturnUsing(function ($sql) use ($expected) {
                $this->assertEquals($expected, $sql);
            });

        $blueprint = new Blueprint($connection, 'users');
        $blueprint->fullText(['firstname', 'lastname'], 'name');

        $oraclePreferences->createPreferences($blueprint);
    }

    public function test_create_preferences_with_other_multiple_full_text()
    {
        $connection = $this->getConnection();
        $oraclePreferences = new OraclePreferences($connection);

        $preferences['name_preference'] = "ctx_ddl.create_preference('name_preference', 'MULTI_COLUMN_DATASTORE');
                ctx_ddl.set_attribute('name_preference', 'COLUMNS', '\"FIRSTNAME\", \"LASTNAME\"');";
        $preferences['product_preference'] = "ctx_ddl.create_preference('product_preference', 'MULTI_COLUMN_DATASTORE');
                ctx_ddl.set_attribute('product_preference', 'COLUMNS', '\"CATEGORY\", \"PRICE\"');";

        $expected = 'BEGIN '.implode(' ', $preferences).' END;';

        $connection->shouldReceive('statement')
            ->once()
            ->andReturnUsing(function ($sql) use ($expected) {
                $this->assertEquals($expected, $sql);
            });

        $blueprint = new Blueprint($connection, 'users_product');
        $blueprint->fullText(['firstname', 'lastname'], 'name');
        $blueprint->fullText(['category', 'price'], 'product');

        $oraclePreferences->createPreferences($blueprint);
    }

    public function test_drop_preferences_by_table_drops_only_existing_derived_names()
    {
        $connection = $this->getConnection();
        $oraclePreferences = new OraclePreferences($connection);
        $longName = strtoupper(OraclePreferences::preferenceName('ARTICLES_TEXT_SEARCH'));

        $connection->shouldReceive('selectFromWriteConnection')
            ->once()
            ->with(m::pattern('/from ctxsys\.ctx_user_indexes where idx_table = \?/'), ['USERS'])
            ->andReturn([(object) ['base' => 'NAME'], (object) ['base' => 'ARTICLES_TEXT_SEARCH'], (object) ['base' => null]]);
        $connection->shouldReceive('selectFromWriteConnection')
            ->once()
            ->with('select pre_name from ctx_user_preferences where pre_name in (?, ?)', ['NAME_PREFERENCE', $longName])
            ->andReturn([(object) ['pre_name' => $longName]]);
        $connection->shouldReceive('statement')
            ->once()
            ->with('BEGIN ctx_ddl.drop_preference(?); END;', [$longName]);

        $oraclePreferences->dropPreferencesByTable('users');
    }

    public function test_alter_table_creates_full_text_preferences_before_indexes(): void
    {
        $connection = $this->getConnection();
        $statements = [];
        $connection->shouldReceive('statement')->andReturnUsing(function ($sql) use (&$statements) {
            $statements[] = $sql;

            return true;
        });
        $builder = new OracleBuilder($connection);

        $builder->table('users', function (Blueprint $table) {
            $table->fullText(['firstname', 'lastname'], 'name');
        });

        $this->assertCount(2, $statements);
        $this->assertSame("BEGIN ctx_ddl.create_preference('name_preference', 'MULTI_COLUMN_DATASTORE');
                ctx_ddl.set_attribute('name_preference', 'COLUMNS', '\"FIRSTNAME\", \"LASTNAME\"'); END;", $statements[0]);
        $this->assertStringContainsString('create index "NAME_0" on "USERS" ("FIRSTNAME")', $statements[1]);
        $this->assertStringContainsString('create index "NAME_1" on "USERS" ("LASTNAME")', $statements[1]);
        $this->assertStringContainsString('datastore name_preference sync(on commit)', $statements[1]);

        $statements = [];
        $builder->table('users', function (Blueprint $table) {
            $table->string('email');
        });

        $this->assertSame(['alter table "USERS" add ( "EMAIL" varchar2(255) not null )'], $statements);
    }

    public function test_alter_table_with_single_full_text_column_does_not_create_preferences(): void
    {
        $connection = $this->getConnection();
        $statements = [];
        $connection->shouldReceive('statement')->andReturnUsing(function ($sql) use (&$statements) {
            $statements[] = $sql;

            return true;
        });
        $builder = new OracleBuilder($connection);

        $builder->table('users', function (Blueprint $table) {
            $table->fullText('name', 'name_search');
        });

        $this->assertCount(1, $statements);
        $this->assertStringContainsString('create index "NAME_SEARCH" on "USERS" ("NAME")', $statements[0]);
        $this->assertStringNotContainsString('ctx_ddl', $statements[0]);
        $this->assertStringNotContainsString('datastore', $statements[0]);
    }

    public function test_drop_preferences_by_table_never_calls_ctx_ddl_without_a_preference()
    {
        $connection = $this->getConnection();
        $oraclePreferences = new OraclePreferences($connection);

        $connection->shouldReceive('selectFromWriteConnection')->once()->andReturn([(object) ['base' => 'FTA']]);
        $connection->shouldReceive('selectFromWriteConnection')->once()->andReturn([]);
        $connection->shouldNotReceive('statement');

        $oraclePreferences->dropPreferencesByTable('users');
    }

    public function test_preference_name_keeps_short_names_and_fits_long_ones_in_30_characters()
    {
        $long = OraclePreferences::preferenceName('articles_text_search');

        $this->assertSame('name_preference', OraclePreferences::preferenceName('name'));
        $this->assertSame(30, strlen($long));
        $this->assertStringStartsWith('articles_t_', $long);
        $this->assertStringEndsWith('_preference', $long);
        $this->assertSame(strtoupper($long), strtoupper(OraclePreferences::preferenceName('ARTICLES_TEXT_SEARCH')));
        $this->assertNotSame($long, OraclePreferences::preferenceName('articles_text_searches'));
    }

    public function test_create_preferences_uses_the_shortened_name()
    {
        $connection = $this->getConnection();
        $oraclePreferences = new OraclePreferences($connection);
        $name = OraclePreferences::preferenceName('articles_text_search');

        $blueprint = new Blueprint($connection, 'articles');
        $blueprint->fullText(['title', 'body'], 'articles_text_search');

        $connection->shouldReceive('statement')
            ->once()
            ->andReturnUsing(function ($sql) use ($name) {
                $this->assertStringContainsString("ctx_ddl.create_preference('{$name}', 'MULTI_COLUMN_DATASTORE');", $sql);
                $this->assertStringContainsString("ctx_ddl.set_attribute('{$name}', 'COLUMNS',", $sql);
            });

        $oraclePreferences->createPreferences($blueprint);
    }

    public function test_drop_all_preferences()
    {
        $connection = $this->getConnection();
        $oraclePreferences = new OraclePreferences($connection);

        $expected = "BEGIN
                FOR c IN (SELECT pre_name FROM ctx_user_preferences) LOOP
                    EXECUTE IMMEDIATE 'BEGIN ctx_ddl.drop_preference(:pre_name); END;'
                    USING c.pre_name;
                END LOOP;
            END;";

        $connection->shouldReceive('statement')
            ->once()
            ->andReturnUsing(function ($sql) use ($expected) {
                $this->assertEquals($expected, $sql);
            });

        $oraclePreferences->dropAllPreferences();
    }

    protected function getConnection(
        ?OracleGrammar $grammar = null,
        ?OracleBuilder $builder = null,
        string $prefix = '',
        int $maxLength = 30,
        string $schemaPrefix = ''
    ) {
        $serverVersion = getenv('SERVER_VERSION') ? getenv('SERVER_VERSION') : '11g';

        $connection = m::mock(Connection::class)
            ->shouldReceive('getConfig')->with('prefix_indexes')->andReturn(null)
            ->shouldReceive('getConfig')->with('server_version')->andReturn($serverVersion)
            ->shouldReceive('getTablePrefix')->andReturn($prefix)
            ->shouldReceive('getMaxLength')->andReturn($maxLength)
            ->shouldReceive('getSchemaPrefix')->andReturn($schemaPrefix)
            ->shouldReceive('isVersionAboveOrEqual')->andReturnUsing(fn ($version) => version_compare($version, $serverVersion, '<='))
            ->shouldReceive('isMaria')->andReturn(false)
            ->getMock();

        $grammar ??= $this->getGrammar($connection);
        $builder ??= $this->getBuilder();

        return $connection
            ->shouldReceive('getSchemaGrammar')->andReturn($grammar)
            ->shouldReceive('getSchemaBuilder')->andReturn($builder)
            ->getMock();
    }

    public function getGrammar(?Connection $connection = null): OracleGrammar
    {
        return new OracleGrammar($connection ?? $this->getConnection());
    }

    public function getBuilder()
    {
        return mock(OracleBuilder::class);
    }
}
