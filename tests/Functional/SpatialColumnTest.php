<?php

namespace Yajra\Oci8\Tests\Functional;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Yajra\Oci8\Tests\TestCase;

class SpatialColumnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'oracle') {
            $this->markTestSkipped('Spatial column coverage is Oracle specific.');
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('spatial_places');
        DB::statement("delete from user_sdo_geom_metadata where table_name = 'SPATIAL_PLACES'");

        parent::tearDown();
    }

    #[Test]
    public function it_stores_a_point_and_finds_it_through_the_spatial_index(): void
    {
        Schema::create('spatial_places', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->geography('location', 'point', 4326)->nullable()->spatialIndex();
        });

        DB::statement(
            "insert into spatial_places (name, location) values ('Milano', mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(9.19, 45.4642, null), null, null))"
        );
        DB::statement(
            "insert into spatial_places (name, location) values ('Roma', mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(12.4964, 41.9028, null), null, null))"
        );

        $metadata = DB::selectOne(
            "select m.srid, (select d.sdo_dimname from table(m.diminfo) d where rownum = 1) as first_dimension from user_sdo_geom_metadata m where m.table_name = 'SPATIAL_PLACES' and m.column_name = 'LOCATION'"
        );
        $index = DB::selectOne(
            "select ityp_name from user_indexes where table_name = 'SPATIAL_PLACES' and index_type = 'DOMAIN'"
        );
        $near_milano = DB::select(
            "select name from spatial_places where sdo_within_distance(location, mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(9.2, 45.47, null), null, null), 'distance=10 unit=KM') = 'TRUE'"
        );

        $this->assertSame('4326', (string) $metadata->srid);
        $this->assertSame('LONG', $metadata->first_dimension);
        $this->assertStringStartsWith('SPATIAL_INDEX', $index->ityp_name);
        $this->assertSame(['Milano'], array_column($near_milano, 'name'));
    }

    #[Test]
    public function a_spatial_point_is_read_through_its_attributes(): void
    {
        Schema::create('spatial_places', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->geometry('location', 'point', 4326)->nullable();
        });

        DB::statement(
            "insert into spatial_places (name, location) values ('Milano', mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(9.19, 45.4642, null), null, null))"
        );

        // OCI8 cannot fetch an object type (ORA-00932): read the point through its scalar attributes instead.
        $point = DB::selectOne('select p.location.sdo_point.x as longitude, p.location.sdo_point.y as latitude from spatial_places p');

        $this->assertEqualsWithDelta(9.19, (float) $point->longitude, 1e-9);
        $this->assertEqualsWithDelta(45.4642, (float) $point->latitude, 1e-9);
    }
}
