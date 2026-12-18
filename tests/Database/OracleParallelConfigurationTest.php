<?php

namespace Yajra\Oci8\Tests\Database;

use Illuminate\Support\ConfigurationUrlParser;
use Orchestra\Testbench\TestCase;
use Yajra\Oci8\Oci8ServiceProvider;

class OracleParallelConfigurationTest extends TestCase
{
    public function test_url_is_resolved_before_switching_to_worker_database(): void
    {
        config([
            'database.default' => 'oracle',
            'database.connections.oracle' => [
                'driver' => 'oracle',
                'url' => 'oracle://app:secret@host/xe',
                'database' => 'fallback',
                'username' => 'fallback',
            ],
        ]);

        $server = $_SERVER;
        try {
            $_SERVER['LARAVEL_PARALLEL_TESTING'] = 1;
            unset($_SERVER['LARAVEL_PARALLEL_TESTING_WITHOUT_DATABASES']);
            (new Oci8ServiceProvider($this->app))->boot();
        } finally {
            $_SERVER = $server;
        }

        $config = config('database.connections.oracle');
        $this->assertArrayNotHasKey('url', $config);
        $this->assertSame('xe', $config['oracle_sid']);
        $this->assertSame('app', $config['database']);
        $this->assertSame('app', $config['username']);

        $config['database'] = 'app_test_2';
        $worker = (new ConfigurationUrlParser)->parseConfiguration($config);
        $this->assertSame('app_test_2', $worker['database']);
        $this->assertSame('xe', $worker['oracle_sid']);
    }
}
