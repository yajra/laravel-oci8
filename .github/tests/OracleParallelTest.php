<?php

namespace Tests\Parallel;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\ParallelTesting;
use Tests\TestCase;

class OracleParallelTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_has_its_own_migrated_oracle_schema(): void
    {
        $token = (int) ParallelTesting::token();
        $this->assertContains($token, [1, 2]);
        $expected = 'LARAVEL_SMOKE_TEST_'.$token;
        $session = DB::selectOne("select user as login_name, sys_context('USERENV', 'CURRENT_SCHEMA') as schema_name from dual");
        $this->assertSame($expected, $session->login_name);
        $this->assertSame($expected, $session->schema_name);

        // Both workers insert the same unique email and hold the transaction open.
        DB::table('users')->insert([
            'name' => $expected,
            'email' => 'parallel@example.test',
            'password' => 'unused',
        ]);

        $marker = storage_path('framework/parallel-worker-');
        file_put_contents($marker.$token, $expected);
        $deadline = microtime(true) + 60;
        while (! file_exists($marker.(3 - $token))) {
            if (microtime(true) >= $deadline) {
                $this->fail('The second Oracle worker did not reach the insert.');
            }
            usleep(100000);
        }

        $this->assertSame([$expected], DB::table('users')->pluck('name')->all());
    }
}
