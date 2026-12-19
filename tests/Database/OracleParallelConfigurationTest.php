<?php

namespace Yajra\Oci8\Tests\Database;

use Illuminate\Database\Connection;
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

        $this->bootParallel();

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

    public function test_dynamic_credentials_are_preserved_across_worker_switches(): void
    {
        config([
            'database.default' => 'oracle',
            'database.connections.oracle' => [
                'driver' => 'oracle',
                'service_name' => 'xe',
                'dynamic' => static function (array &$config) {
                    $config['username'] = 'app';
                    $config['password'] = 'secret';
                },
            ],
        ]);

        $this->bootParallel();

        $this->assertSame('app', config('database.connections.oracle.database'));
        config(['database.connections.oracle.database' => 'app_test_2']);
        $worker = config('database.connections.oracle');
        $this->assertArrayNotHasKey('dynamic', $worker);
        $this->assertSame('app', $worker['username']);
        $this->assertSame('secret', $worker['password']);
        $this->assertSame('xe', $worker['service_name']);
        $this->assertArrayHasKey('oracle_sid', $worker);
    }

    public function test_cached_connection_is_replaced_with_resolved_provisioning_user(): void
    {
        config([
            'database.default' => 'oracle',
            'database.connections.oracle' => [
                'driver' => 'oracle',
                'database' => 'xe',
                'username' => 'fallback',
                'dynamic' => static function (array &$config) {
                    $config['username'] = 'app';
                    $config['password'] = 'secret';
                },
            ],
        ]);
        $db = $this->app['db'];
        $db->extend('oracle', static fn ($config) => new Connection(null, $config['database'], '', $config));
        $this->assertSame('xe', $db->getConfig('database'));

        $this->bootParallel();

        $this->assertSame('app', $db->getConfig('database'));
        $this->assertSame('xe', $db->getConfig('oracle_sid'));
    }

    private function bootParallel(): void
    {
        $server = $_SERVER;
        try {
            $_SERVER['LARAVEL_PARALLEL_TESTING'] = 1;
            unset($_SERVER['LARAVEL_PARALLEL_TESTING_WITHOUT_DATABASES']);
            (new Oci8ServiceProvider($this->app))->boot();
        } finally {
            $_SERVER = $server;
        }
    }
}
