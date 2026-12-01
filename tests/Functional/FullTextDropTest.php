<?php

namespace Yajra\Oci8\Tests\Functional;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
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
}
