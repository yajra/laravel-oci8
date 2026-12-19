<?php

namespace Functional;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Yajra\Oci8\Schema\OracleBlueprint as Blueprint;
use Yajra\Oci8\Tests\TestCase;

class OracleSchemaStateTest extends TestCase
{
    #[Test]
    public function it_imports_an_unprivileged_dump_into_an_isolated_worker(): void
    {
        if (getenv('ORACLE_TOOLS') !== 'true') {
            $this->markTestSkipped('Requires Oracle export and import tools.');
        }

        $owner = 'DUMP_'.strtoupper(bin2hex(random_bytes(5)));
        $worker = $owner.'_TEST_1';
        $path = sys_get_temp_dir().'/'.$owner.'.dmp';
        $builder = DB::connection()->getSchemaBuilder();
        $created = [];

        try {
            foreach ([$owner, $worker] as $user) {
                $builder->createDatabase($user);
                $created[] = $user;
                config(['database.connections.'.$user => $this->oracleConfig([
                    'oracle_sid' => $this->dataBase(),
                    'database' => $user,
                ])]);
            }

            $source = DB::connection($owner);
            $source->statement('CREATE TABLE dump_probe (id NUMBER)');
            $source->statement('INSERT INTO dump_probe VALUES (1)');
            $source->getSchemaState()->dump($source, $path);

            $target = DB::connection($worker);
            $target->getSchemaState()->load($path);
            $this->assertSame(0, $target->table('dump_probe')->count());
            $this->assertSame(1, $source->table('dump_probe')->count());
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
            foreach (array_reverse($created) as $user) {
                DB::purge($user);
                $builder->dropDatabaseIfExists($user);
            }
        }
    }

    #[Test]
    public function it_can_dump_schema_state()
    {
        if (getenv('ORACLE_TOOLS') !== 'true') {
            $this->markTestSkipped('This is only supported when Oracle tools are available!');
        }
        if (Schema::hasTable('test_dump')) {
            Schema::drop('test_dump');
        }

        Schema::create('test_dump', function (Blueprint $blueprint) {
            $blueprint->increments('id');
        });

        $this->getConnection()->getSchemaState()->dump($this->getConnection(), '/tmp/schema.dmp');
        $this->assertFileExists('/tmp/schema.dmp');
    }

    #[Test]
    public function it_can_load_schema_state()
    {
        if (getenv('ORACLE_TOOLS') !== 'true') {
            $this->markTestSkipped('This is only supported when Oracle tools are available!');
        }

        $this->getConnection()->getSchemaState()->load('/tmp/schema.dmp');
        $this->assertTrue(Schema::hasTable('test_dump'));
    }
}
