<?php

namespace Yajra\Oci8\Tests\Functional;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Yajra\Oci8\Schema\OraclePreferences;
use Yajra\Oci8\Tests\TestCase;

class FullTextDropTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'oracle') {
            $this->markTestSkipped('Oracle Text coverage is Oracle specific.');
        }

        if (DB::selectOne("select count(*) as enabled from all_users where username = 'CTXSYS'")->enabled == 0) {
            $this->markTestSkipped('Oracle Text (CTXSYS) is not installed.');
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('fulltext_articles');

        parent::tearDown();
    }

    #[Test]
    public function it_drops_a_table_whose_context_index_has_no_preference(): void
    {
        Schema::create('fulltext_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            // Oracle Text on 11g caps index names at 25 bytes (DRG-11439).
            $table->fullText('title', 'fta_title');
        });

        $this->assertSame(0, (int) DB::selectOne(
            "select count(*) as preferences from ctx_user_preferences where pre_name like 'FTA%'"
        )->preferences);

        Schema::dropIfExists('fulltext_articles');

        $this->assertFalse(Schema::hasTable('fulltext_articles'));
    }

    #[Test]
    public function it_drops_the_preference_of_a_multi_column_context_index(): void
    {
        // A multi-column index creates a preference through CTX_DDL, which needs the CTXAPP role.
        if (DB::selectOne("select count(*) as granted from session_roles where role = 'CTXAPP'")->granted == 0) {
            $this->markTestSkipped('The test user cannot execute CTX_DDL (CTXAPP role).');
        }

        Schema::create('fulltext_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('body');
            // A short name: Oracle Text caps preference names at 30 characters.
            $table->fullText(['title', 'body'], 'fta_tb');
        });

        $preferences = fn (): int => (int) DB::selectOne(
            "select count(*) as preferences from ctx_user_preferences where pre_name = 'FTA_TB_PREFERENCE'"
        )->preferences;

        $this->assertSame(1, $preferences());

        Schema::dropIfExists('fulltext_articles');

        $this->assertFalse(Schema::hasTable('fulltext_articles'));
        $this->assertSame(0, $preferences());
    }

    #[Test]
    public function it_creates_and_drops_the_preference_of_a_long_index_name(): void
    {
        if (DB::selectOne("select count(*) as granted from session_roles where role = 'CTXAPP'")->granted == 0) {
            $this->markTestSkipped('The test user cannot execute CTX_DDL (CTXAPP role).');
        }

        // "articles_text_search_preference" is 31 characters: Oracle Text refused it (DRG-10706).
        Schema::create('fulltext_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('body');
            $table->fullText(['title', 'body'], 'articles_text_search');
        });

        $name = strtoupper(OraclePreferences::preferenceName('articles_text_search'));
        $preferences = fn (): int => (int) DB::selectOne(
            'select count(*) as preferences from ctx_user_preferences where pre_name = ?',
            [$name]
        )->preferences;

        $this->assertSame(30, strlen($name));
        $this->assertSame(1, $preferences());

        Schema::dropIfExists('fulltext_articles');

        $this->assertFalse(Schema::hasTable('fulltext_articles'));
        $this->assertSame(0, $preferences());
    }
}
