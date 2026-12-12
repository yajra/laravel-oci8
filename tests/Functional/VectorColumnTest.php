<?php

namespace Yajra\Oci8\Tests\Functional;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Yajra\Oci8\Tests\TestCase;

class VectorColumnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();

        if ($connection->getDriverName() !== 'oracle') {
            $this->markTestSkipped('Vector column coverage is Oracle specific.');
        }

        if ($connection->isVersionBelow('23ai')) {
            $this->markTestSkipped('Vectors require Oracle 23ai or newer.');
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('vector_documents');

        parent::tearDown();
    }

    #[Test]
    public function it_ranks_rows_by_cosine_similarity(): void
    {
        Schema::create('vector_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->vector('embedding', 3)->invisible();
            $table->vectorIndex('embedding');
        });

        // Vectors are written as their JSON text, which to_vector() reads.
        foreach (['north' => [0, 1, 0], 'north-east' => [1, 1, 0], 'east' => [1, 0, 0], 'south' => [0, -1, 0]] as $name => $vector) {
            DB::statement(
                'insert into vector_documents (name, embedding) values (?, to_vector(?))',
                [$name, json_encode($vector)]
            );
        }

        $similar = DB::table('vector_documents')
            ->select('name')
            ->whereVectorSimilarTo('embedding', [0, 1, 0], 0.5)
            ->pluck('name')
            ->all();

        $this->assertSame(['north', 'north-east'], $similar);
    }

    #[Test]
    public function a_vector_index_is_dropped_on_rollback(): void
    {
        Schema::create('vector_documents', function (Blueprint $table): void {
            $table->id();
            $table->vector('embedding', 3);
        });

        Schema::table('vector_documents', function (Blueprint $table): void {
            $table->vectorIndex('embedding', 'vector_documents_embedding_vix');
        });

        $created = DB::selectOne(
            "select count(*) as total from user_indexes where index_name = 'VECTOR_DOCUMENTS_EMBEDDING_VIX'"
        );

        Schema::table('vector_documents', function (Blueprint $table): void {
            $table->dropVectorIndex('vector_documents_embedding_vix');
        });

        $dropped = DB::selectOne(
            "select count(*) as total from user_indexes where index_name = 'VECTOR_DOCUMENTS_EMBEDDING_VIX'"
        );

        $this->assertSame(1, (int) $created->total);
        $this->assertSame(0, (int) $dropped->total);
    }

    #[Test]
    public function it_binds_a_long_query_vector(): void
    {
        Schema::create('vector_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->vector('embedding')->invisible();
        });

        $vector = array_map(fn (int $i): float => round(sin($i) / 3, 8), range(1, 1536));
        DB::statement(
            'insert into vector_documents (name, embedding) values (?, to_vector(?))',
            ['long', json_encode($vector)]
        );

        $distance = DB::table('vector_documents')
            ->select('name')
            ->whereVectorDistanceLessThan('embedding', $vector, 0.0001)
            ->value('name');

        $this->assertSame('long', $distance);
    }
}
