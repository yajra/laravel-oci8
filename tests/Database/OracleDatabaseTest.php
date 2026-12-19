<?php

namespace Yajra\Oci8\Tests\Database;

use Illuminate\Database\QueryException;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Yajra\Oci8\Connectors\OracleConnector;
use Yajra\Oci8\Oci8Connection;
use Yajra\Oci8\Schema\OracleBuilder;
use Yajra\Oci8\Schema\OracleSchemaState;

class OracleDatabaseTest extends TestCase
{
    private array $config = [
        'name' => 'oracle',
        'oracle_sid' => 'xe',
        'database' => 'app_test_2',
        'username' => 'app',
        'password' => 'secret',
        'prefix_schema' => 'app',
        'session' => ['current_schema' => 'app'],
    ];

    public function test_create_and_drop_user(): void
    {
        $pdo = $this->createMock(PDO::class);
        $password = OracleBuilder::databasePassword('APP_TEST_2', 'secret');
        $pdo->expects($this->once())->method('exec')->with('CREATE USER "APP_TEST_2" IDENTIFIED BY "'.$password.'"')->willReturn(0);
        $connection = new Oci8Connection($pdo, 'xe', '', $this->config);
        $builder = $connection->getSchemaBuilder();
        $statement = $this->createMock(PDOStatement::class);
        $statement->expects($this->exactly(2))->method('execute')->willReturn(true);
        $queries = [];
        $pdo->expects($this->exactly(2))->method('prepare')->willReturnCallback(function ($sql) use (&$queries, $statement) {
            $queries[] = $sql;

            return $statement;
        });

        $this->assertTrue($builder->createDatabase('app_test_2'));
        $this->assertTrue($builder->dropDatabaseIfExists('app_test_2'));
        $this->assertStringContainsString('GRANT CREATE SESSION', $queries[0]);
        $this->assertStringContainsString('DROP USER "APP_TEST_2" CASCADE', $queries[1]);
        $this->assertStringContainsString('SQLCODE != -1918', $queries[1]);
    }

    public function test_create_user_failure_hides_password_and_driver_exception(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->once())->method('exec')->willReturnCallback(function ($sql) {
            throw new \PDOException($sql);
        });
        $pdo->expects($this->never())->method('prepare');
        $connection = new Oci8Connection($pdo, 'xe', '', $this->config);

        try {
            $connection->getSchemaBuilder()->createDatabase('app_test_2');
            $this->fail('Expected user creation to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Failed to create Oracle user APP_TEST_2.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
    }

    public function test_worker_imports_single_schema_dump_as_itself(): void
    {
        $this->config['service_name'] = 'xe';
        $pdo = $this->connector('1')->connectParallel($this->config);
        $connection = new Oci8Connection($pdo, 'xe', '', $this->config);
        $process = $this->createMock(Process::class);
        $process->expects($this->once())->method('mustRun')->with(null, $this->callback(function ($env) {
            return $env['ORACLE_PASSWORD'] === OracleBuilder::databasePassword('APP_TEST_2', 'secret')
                && $env['LARAVEL_LOAD_USER'] === 'APP_TEST_2';
        }))->willReturnSelf();
        $state = new OracleSchemaState($connection, null, function ($command) use ($process) {
            $this->assertStringContainsString('FULL=Y', $command);
            $this->assertStringNotContainsString('FROMUSER', $command);
            $this->assertStringNotContainsString('TOUSER', $command);

            return $process;
        });

        $state->load('schema.dmp');
    }

    public function test_worker_name_limit_includes_the_token(): void
    {
        $this->config['database'] = str_repeat('a', 24).'_test_1';
        $connector = $this->createPartialMock(OracleConnector::class, ['connect']);
        $connector->expects($this->never())->method('connect');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('30-byte limit');
        $connector->connectParallel($this->config);
    }

    public function test_worker_name_respects_configured_limit(): void
    {
        $name = str_repeat('a', 23).'_test_1';
        $this->assertSame(strtoupper($name), OracleBuilder::databaseUser($name, 30));
        $this->assertSame(strtoupper($name).'0', OracleBuilder::databaseUser($name.'0', 128));
    }

    public function test_invalid_name_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        OracleBuilder::databaseUser('app" CASCADE');
    }

    public function test_worker_uses_original_sid_and_own_schema(): void
    {
        $connector = $this->connector('1');
        $connector->connectParallel($this->config);
        $this->assertSame('APP_TEST_2', $this->config['username']);
        $this->assertSame('app_test_2', $this->config['database']);
        $this->assertSame('', $this->config['prefix_schema']);
        $this->assertSame([], $this->config['session']);
        $this->assertSame('APP_TEST_2', $this->config['schema']);
        $this->assertSame(OracleBuilder::databasePassword('app_test_2', 'secret'), $this->config['password']);
    }

    public function test_missing_user_triggers_laravel_provisioning(): void
    {
        $connector = $this->connector('0');
        $this->expectException(QueryException::class);
        $connector->connectParallel($this->config);
    }

    private function connector(string $count): OracleConnector
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->expects($this->once())->method('execute')->with([':username' => 'APP_TEST_2'])->willReturn(true);
        $statement->method('fetchColumn')->willReturn($count);
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->once())->method('prepare')->willReturn($statement);
        $connector = $this->getMockBuilder(OracleConnector::class)->onlyMethods(['connect'])->getMock();
        $connector->expects($this->exactly(1 + (int) $count))->method('connect')->willReturnCallback(function ($config) use ($pdo) {
            $this->assertSame('xe', $config['database']);

            return $pdo;
        });

        return $connector;
    }
}
