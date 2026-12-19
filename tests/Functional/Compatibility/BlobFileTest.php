<?php

namespace Yajra\Oci8\Tests\Functional\Compatibility;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Yajra\Oci8\Oci8Connection;
use Yajra\Oci8\Tests\TestCase;

class BlobFileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('blob_files', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->binary('contents')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::drop('blob_files');

        parent::tearDown();
    }

    #[Test]
    public function it_can_create_and_get_a_file_stored_in_a_blob(): void
    {
        $contents = str_repeat("\x00\xFFLaravel OCI8 BLOB\x10", 3000);
        $file = UploadedFile::fake()->createWithContent('payload.bin', $contents);
        $stream = fopen($file->getRealPath(), 'rb');

        try {
            $blobFile = BlobFile::create([
                'filename' => $file->getClientOriginalName(),
                'contents' => $stream,
            ]);
        } finally {
            fclose($stream);
        }
        $storedBlobFile = BlobFile::findOrFail($blobFile->id);

        $this->assertSame('payload.bin', $storedBlobFile->filename);
        $storedContents = $storedBlobFile->contents;
        if (! $this->isPgsql() && ! $this->isMariaDb()) {
            $this->assertIsResource($storedContents);
            $this->assertSame('stream', get_resource_type($storedContents));
        }

        if (is_resource($storedContents)) {
            $stream = $storedContents;
            try {
                $this->assertTrue(rewind($stream));
                $storedContents = stream_get_contents($stream);
            } finally {
                fclose($stream);
            }
        }

        $this->assertIsString($storedContents);
        $this->assertSame(strlen($contents), strlen($storedContents));
        $this->assertSame(hash('sha256', $contents), hash('sha256', $storedContents));
    }

    #[Test]
    public function it_can_save_a_blob_with_a_raw_sql_listener_and_render_the_log_after_close(): void
    {
        if ($this->isPgsql() || $this->isMariaDb()) {
            $this->markTestSkipped('LOB redaction is Oracle-specific.');
        }

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query->toRawSql();
        });
        DB::enableQueryLog();
        $stream = fopen('data://text/plain,private-payload', 'r');

        try {
            $file = BlobFile::create(['filename' => 'logged.bin', 'contents' => $stream]);
        } finally {
            fclose($stream);
        }

        $this->assertTrue($file->exists);
        $this->assertGreaterThan(0, $file->getKey());
        $sql = end($queries);
        $this->assertStringContainsString("'logged.bin'", $sql);
        $this->assertStringContainsString("'[LOB]'", $sql);
        $this->assertContains($sql, array_column(DB::getRawQueryLog(), 'raw_query'));
        $this->assertSame(1, BlobFile::count());
        $this->assertTrue(BlobFile::whereKey($file->getKey())->exists());
    }

    #[Test]
    public function it_redacts_mixed_insert_lob_bindings_in_the_raw_query_log(): void
    {
        if ($this->isPgsql() || $this->isMariaDb()) {
            $this->markTestSkipped('insertLob is Oracle-specific.');
        }

        Schema::table('blob_files', function (Blueprint $table) {
            $table->binary('thumbnail')->nullable();
        });

        DB::enableQueryLog();
        $stream = fopen('data://text/plain,private-payload', 'r');

        try {
            DB::table('blob_files')->insertLob(
                ['filename' => 'mixed.bin', 'contents' => $stream],
                ['thumbnail' => 'preview']
            );
        } finally {
            fclose($stream);
        }

        $log = DB::getRawQueryLog();
        $sql = end($log)['raw_query'];
        $this->assertStringContainsString("'mixed.bin'", $sql);
        $this->assertStringContainsString("'[LOB]'", $sql);
    }

    #[Test]
    public function it_can_insert_and_get_a_stream_stored_in_a_blob(): void
    {
        $contents = str_repeat("\x00\xFFLaravel OCI8 BLOB\x10", 3000);
        $file = UploadedFile::fake()->createWithContent('inserted-payload.bin', $contents);
        $stream = fopen($file->getRealPath(), 'rb');

        try {
            $inserted = DB::table('blob_files')->insert([
                'filename' => $file->getClientOriginalName(),
                'contents' => $stream,
            ]);
        } finally {
            fclose($stream);
        }
        $storedBlobFile = DB::table('blob_files')
            ->where('filename', 'inserted-payload.bin')
            ->first();

        $this->assertTrue($inserted);
        $this->assertNotNull($storedBlobFile);
        $this->assertSame('inserted-payload.bin', $storedBlobFile->filename);
        $storedContents = $storedBlobFile->contents;
        if (! $this->isPgsql() && ! $this->isMariaDb()) {
            $this->assertIsResource($storedContents);
            $this->assertSame('stream', get_resource_type($storedContents));
        }

        if (is_resource($storedContents)) {
            $stream = $storedContents;
            try {
                $this->assertTrue(rewind($stream));
                $storedContents = stream_get_contents($stream);
            } finally {
                fclose($stream);
            }
        }

        $this->assertIsString($storedContents);
        $this->assertSame(strlen($contents), strlen($storedContents));
        $this->assertSame(hash('sha256', $contents), hash('sha256', $storedContents));
    }

    public static function nullableBlobBatches(): array
    {
        return [
            'insert, null first' => ['insert', true],
            'insert, stream first' => ['insert', false],
            'upsert, null first' => ['upsert', true],
            'upsert, stream first' => ['upsert', false],
        ];
    }

    #[Test]
    #[DataProvider('nullableBlobBatches')]
    public function it_can_write_a_batch_with_a_blob_stream_and_null(string $method, bool $nullFirst): void
    {
        $contents = "\x00\xFFLaravel OCI8 BLOB\x10";
        $stream = fopen('php://temp', 'w+b');

        try {
            fwrite($stream, $contents);
            rewind($stream);

            $rows = [
                ['id' => 1, 'filename' => 'missing.bin', 'contents' => null],
                ['id' => 2, 'filename' => 'payload.bin', 'contents' => $stream],
            ];
            if (! $nullFirst) {
                $rows = array_reverse($rows);
            }

            if ($method === 'upsert') {
                DB::table('blob_files')->insert(['id' => 2, 'filename' => 'payload.bin']);
                DB::table('blob_files')->upsert($rows, 'id', ['contents']);
            } else {
                DB::table('blob_files')->insert($rows);
            }
        } finally {
            fclose($stream);
        }

        $files = DB::table('blob_files')->orderBy('id')->get();
        $this->assertCount(2, $files);
        $this->assertNull($files[0]->contents);
        $stored = $files[1]->contents;

        try {
            $this->assertSame($contents, is_resource($stored) ? stream_get_contents($stored) : $stored);
        } finally {
            if (is_resource($stored)) {
                fclose($stored);
            }
        }
    }

    #[Test]
    public function it_retries_a_blob_insert_from_the_original_stream_offset(): void
    {
        if ($this->isPgsql() || $this->isMariaDb()) {
            $this->markTestSkipped('BLOB connection retries are Oracle-specific.');
        }

        $connection = new class(DB::connection()->getPdo(), config: DB::connection()->getConfig()) extends Oci8Connection
        {
            public int $attempts = 0;

            public function bindValues($statement, $bindings): void
            {
                parent::bindValues($statement, $bindings);

                // Fail after OCI8 has consumed the stream, before executing the insert.
                if (++$this->attempts === 1) {
                    throw new PDOException('ORA-03113: end-of-file on communication channel');
                }
            }
        };
        $connection->setReconnector(function (Oci8Connection $connection) {
            $connection->setPdo(DB::reconnect()->getPdo());
        });

        $contents = str_repeat("\x00\xFFLaravel OCI8 BLOB\x10", 3000);
        $stream = fopen('php://temp', 'w+b');

        try {
            fwrite($stream, 'prefix'.$contents);
            $this->assertSame(0, fseek($stream, strlen('prefix')));

            $connection->table('blob_files')->insert([
                'filename' => 'retry.bin',
                'contents' => $stream,
            ]);
        } finally {
            fclose($stream);
        }

        $this->assertSame(2, $connection->attempts);
        $stored = DB::table('blob_files')->where('filename', 'retry.bin')->sole()->contents;
        $this->assertIsResource($stored);

        try {
            $this->assertSame($contents, stream_get_contents($stored));
        } finally {
            fclose($stored);
        }
    }

    #[Test]
    public function it_can_insert_and_get_a_short_stream_stored_in_a_blob(): void
    {
        $contents = str_repeat("\x00\xFFLaravel OCI8 BLOB\x10", 100);
        $file = UploadedFile::fake()->createWithContent('short-payload.bin', $contents);
        $stream = fopen($file->getRealPath(), 'rb');

        $this->assertLessThanOrEqual(3999, strlen($contents));

        try {
            $inserted = DB::table('blob_files')->insert([
                'filename' => $file->getClientOriginalName(),
                'contents' => $stream,
            ]);
        } finally {
            fclose($stream);
        }
        $storedBlobFile = DB::table('blob_files')
            ->where('filename', 'short-payload.bin')
            ->first();

        $this->assertTrue($inserted);
        $this->assertNotNull($storedBlobFile);
        $this->assertSame('short-payload.bin', $storedBlobFile->filename);
        $storedContents = $storedBlobFile->contents;
        if (! $this->isPgsql() && ! $this->isMariaDb()) {
            $this->assertIsResource($storedContents);
            $this->assertSame('stream', get_resource_type($storedContents));
        }

        if (is_resource($storedContents)) {
            $stream = $storedContents;
            try {
                $this->assertTrue(rewind($stream));
                $storedContents = stream_get_contents($stream);
            } finally {
                fclose($stream);
            }
        }

        $this->assertIsString($storedContents);
        $this->assertSame(strlen($contents), strlen($storedContents));
        $this->assertSame(hash('sha256', $contents), hash('sha256', $storedContents));
    }

    #[Test]
    public function it_can_stream_a_512_mb_file_into_a_blob_with_bounded_memory(): void
    {
        if ($this->isPgsql() || $this->isMariaDb()) {
            $this->markTestSkipped('The large BLOB stream test is Oracle-specific.');
        }

        $stream = tmpfile();
        $this->assertIsResource($stream);
        $this->assertTrue(ftruncate($stream, 512 * 1024 * 1024));
        rewind($stream);

        memory_reset_peak_usage();
        $memoryBefore = memory_get_usage(true);

        try {
            $inserted = DB::table('blob_files')->insert([
                'filename' => 'large-payload.bin',
                'contents' => $stream,
            ]);
            $memoryIncrease = memory_get_peak_usage(true) - $memoryBefore;
        } finally {
            fclose($stream);
        }

        $storedBlob = (array) DB::selectOne(
            'select filename, DBMS_LOB.GETLENGTH(contents) as content_length from blob_files where filename = ?',
            ['large-payload.bin']
        );

        $this->assertTrue($inserted);
        $this->assertSame('large-payload.bin', $storedBlob['filename']);
        $this->assertSame(512 * 1024 * 1024, (int) $storedBlob['content_length']);
        $this->assertLessThanOrEqual(64 * 1024 * 1024, $memoryIncrease);
    }

    #[Test]
    public function it_can_upload_and_download_a_1_gb_blob_as_a_stream_with_a_256_mb_memory_limit(): void
    {
        if ($this->isPgsql() || $this->isMariaDb()) {
            $this->markTestSkipped('The large BLOB stream test is Oracle-specific.');
        }

        $previousMemoryLimit = ini_get('memory_limit');
        $upload = $download = $blob = null;

        try {
            $this->assertNotFalse(ini_set('memory_limit', '256M'));
            $this->assertSame('256M', ini_get('memory_limit'));
            memory_reset_peak_usage();
            $memoryBefore = memory_get_usage(true);

            $upload = tmpfile();
            $download = tmpfile();
            $this->assertIsResource($upload);
            $this->assertIsResource($download);

            $fileSize = 1024 * 1024 * 1024;
            $chunk = random_bytes(1024 * 1024);
            $expectedHash = hash_init('sha256');

            for ($written = 0; $written < $fileSize; $written += strlen($chunk)) {
                $this->assertSame(strlen($chunk), fwrite($upload, $chunk));
                hash_update($expectedHash, $chunk);
            }
            unset($chunk);
            $this->assertTrue(rewind($upload));

            $this->assertTrue(DB::table('blob_files')->insert([
                'filename' => 'one-gb-payload.bin',
                'contents' => $upload,
            ]));

            $storedBlobFile = DB::table('blob_files')
                ->where('filename', 'one-gb-payload.bin')
                ->first();

            $this->assertNotNull($storedBlobFile);
            $blob = $storedBlobFile->contents;
            $this->assertIsResource($blob);
            $this->assertSame('stream', get_resource_type($blob));
            $this->assertSame(0, ftell($blob));
            $this->assertSame($fileSize, stream_copy_to_stream($blob, $download));
            $this->assertSame($fileSize, fstat($download)['size']);

            $this->assertTrue(rewind($download));
            $actualHash = hash_init('sha256');
            $this->assertSame($fileSize, hash_update_stream($actualHash, $download));
            $this->assertSame(hash_final($expectedHash), hash_final($actualHash));
            $this->assertLessThanOrEqual(
                64 * 1024 * 1024,
                memory_get_peak_usage(true) - $memoryBefore
            );
        } finally {
            foreach ([$blob, $download, $upload] as $stream) {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
            ini_set('memory_limit', $previousMemoryLimit);
        }
    }
}

class BlobFile extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
