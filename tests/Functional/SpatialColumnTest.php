<?php

namespace Yajra\Oci8\Tests\Functional;

use Illuminate\Database\QueryException;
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
        DB::statement("delete from mdsys.user_sdo_geom_metadata where table_name = 'SPATIAL_PLACES'");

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
            "select m.srid, (select d.sdo_dimname from table(m.diminfo) d where rownum = 1) as first_dimension from mdsys.user_sdo_geom_metadata m where m.table_name = 'SPATIAL_PLACES' and m.column_name = 'LOCATION'"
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
    public function a_spatial_index_in_a_later_migration_uses_the_srid_declared_with_the_column(): void
    {
        Schema::create('spatial_places', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->geography('location', 'point', 4326)->nullable();
        });

        DB::statement(
            "insert into spatial_places (name, location) values ('Milano', mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(9.19, 45.4642, null), null, null))"
        );

        Schema::table('spatial_places', function (Blueprint $table): void {
            $table->spatialIndex('location');
        });

        DB::statement(
            "insert into spatial_places (name, location) values ('Roma', mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(12.4964, 41.9028, null), null, null))"
        );

        $metadata = DB::selectOne(
            "select m.srid, (select d.sdo_dimname from table(m.diminfo) d where rownum = 1) as first_dimension from mdsys.user_sdo_geom_metadata m where m.table_name = 'SPATIAL_PLACES' and m.column_name = 'LOCATION'"
        );
        $index = DB::selectOne(
            "select domidx_opstatus from user_indexes where table_name = 'SPATIAL_PLACES' and index_type = 'DOMAIN'"
        );
        $near_milano = DB::select(
            "select name from spatial_places where sdo_within_distance(location, mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(9.2, 45.47, null), null, null), 'distance=10 unit=KM') = 'TRUE'"
        );

        $this->assertSame('4326', (string) $metadata->srid);
        $this->assertSame('LONG', $metadata->first_dimension);
        $this->assertSame('VALID', $index->domidx_opstatus);
        $this->assertSame(['Milano'], array_column($near_milano, 'name'));
    }

    #[Test]
    public function a_spatial_index_in_a_later_migration_keeps_the_existing_metadata(): void
    {
        Schema::create('spatial_places', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->geography('location', 'point', 4326)->nullable();
        });

        DB::statement(
            "update mdsys.user_sdo_geom_metadata set diminfo = mdsys.sdo_dim_array(mdsys.sdo_dim_element('LONG', -180, 180, 0.5), mdsys.sdo_dim_element('LAT', -90, 90, 0.5)) where table_name = 'SPATIAL_PLACES' and column_name = 'LOCATION'"
        );
        DB::statement(
            "insert into spatial_places (name, location) values ('Milano', mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(9.19, 45.4642, null), null, null))"
        );
        DB::statement(
            "insert into spatial_places (name, location) values ('Roma', mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(12.4964, 41.9028, null), null, null))"
        );

        Schema::table('spatial_places', function (Blueprint $table): void {
            $table->spatialIndex('location');
        });

        $metadata = DB::select(
            "select m.srid, d.sdo_dimname as dimension, d.sdo_tolerance as tolerance from mdsys.user_sdo_geom_metadata m, table(m.diminfo) d where m.table_name = 'SPATIAL_PLACES' and m.column_name = 'LOCATION'"
        );
        $index = DB::selectOne(
            "select ityp_name, domidx_opstatus from user_indexes where table_name = 'SPATIAL_PLACES' and index_type = 'DOMAIN'"
        );
        $near_milano = DB::select(
            "select name from spatial_places where sdo_within_distance(location, mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(9.2, 45.47, null), null, null), 'distance=10 unit=KM') = 'TRUE'"
        );

        $this->assertSame(['LONG', 'LAT'], array_column($metadata, 'dimension'));
        $this->assertSame(['4326', '4326'], array_map('strval', array_column($metadata, 'srid')));
        $this->assertEqualsWithDelta([0.5, 0.5], array_map('floatval', array_column($metadata, 'tolerance')), 1e-9);
        $this->assertStringStartsWith('SPATIAL_INDEX', $index->ityp_name);
        $this->assertSame('VALID', $index->domidx_opstatus);
        $this->assertSame(['Milano'], array_column($near_milano, 'name'));
    }

    #[Test]
    public function a_column_created_with_its_index_replaces_metadata_left_by_a_dropped_table(): void
    {
        // Oracle keeps USER_SDO_GEOM_METADATA rows after DROP TABLE: this one stands for a Cartesian
        // column of an earlier table of the same name.
        $this->insertCartesianMetadata();

        Schema::create('spatial_places', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->geography('location', 'point', 4326)->nullable()->spatialIndex();
        });

        DB::statement(
            "insert into spatial_places (name, location) values ('Milano', mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(9.19, 45.4642, null), null, null))"
        );

        $metadata = DB::selectOne(
            "select m.srid, (select d.sdo_dimname from table(m.diminfo) d where rownum = 1) as first_dimension from mdsys.user_sdo_geom_metadata m where m.table_name = 'SPATIAL_PLACES' and m.column_name = 'LOCATION'"
        );
        $near_milano = DB::select(
            "select name from spatial_places where sdo_within_distance(location, mdsys.sdo_geometry(2001, 4326, mdsys.sdo_point_type(9.2, 45.47, null), null, null), 'distance=10 unit=KM') = 'TRUE'"
        );

        $this->assertSame('4326', (string) $metadata->srid);
        $this->assertSame('LONG', $metadata->first_dimension);
        $this->assertSame(['Milano'], array_column($near_milano, 'name'));
    }

    #[Test]
    public function spatial_registration_preserves_an_application_table_named_user_sdo_geom_metadata(): void
    {
        DB::statement('create table user_sdo_geom_metadata (table_name varchar2(128), column_name varchar2(128), diminfo mdsys.sdo_dim_array, srid number)');

        try {
            DB::statement("insert into user_sdo_geom_metadata (table_name, column_name, srid) values ('SPATIAL_PLACES', 'LOCATION', 3857)");

            Schema::create('spatial_places', function (Blueprint $table): void {
                $table->geography('location', 'point', 4326)->nullable();
                $table->geometry('outline')->nullable();
            });

            $this->assertSame(4326, (int) DB::scalar(
                "select srid from mdsys.user_sdo_geom_metadata where table_name = 'SPATIAL_PLACES' and column_name = 'LOCATION'"
            ));

            // Only Oracle's metadata contains OUTLINE when the index is added later.
            Schema::table('spatial_places', function (Blueprint $table): void {
                $table->spatialIndex('outline');
            });

            Schema::drop('spatial_places');

            $this->assertSame([], $this->spatialColumns());
            $this->assertSame(1, (int) DB::scalar('select count(*) from user_sdo_geom_metadata'));
            $this->assertSame(3857, (int) DB::scalar('select srid from user_sdo_geom_metadata'));
        } finally {
            DB::statement('drop table user_sdo_geom_metadata');
        }
    }

    #[Test]
    public function an_owner_qualified_table_is_keyed_by_its_bare_name(): void
    {
        $owner = DB::connection()->getConfig('username');

        foreach (['spatial_places', "{$owner}.spatial_places"] as $reference) {
            Schema::create($reference, function (Blueprint $table): void {
                $table->string('name');
                $table->geography('location', 'point', 4326)->nullable()->spatialIndex();
            });

            $metadata = DB::select(
                "select table_name, srid from mdsys.user_sdo_geom_metadata where column_name = 'LOCATION' and table_name like '%SPATIAL_PLACES'"
            );
            $index = DB::selectOne(
                "select domidx_opstatus from user_indexes where table_name = 'SPATIAL_PLACES' and index_type = 'DOMAIN'"
            );

            $this->assertSame(['SPATIAL_PLACES'], array_column($metadata, 'table_name'), $reference);
            $this->assertSame('4326', (string) $metadata[0]->srid, $reference);
            $this->assertSame('VALID', $index->domidx_opstatus, $reference);

            Schema::drop($reference);

            $this->assertSame([], $this->spatialColumns(), $reference);
        }
    }

    #[Test]
    public function a_table_recreated_after_drop_if_exists_can_index_cartesian_points(): void
    {
        Schema::create('spatial_places', function (Blueprint $table): void {
            $table->geography('location', 'point', 4326)->nullable();
        });

        Schema::dropIfExists('spatial_places');

        // Raw DDL leaves the old SRID in place if the drop missed it. Indexing then fails with ORA-13365.
        DB::statement('create table spatial_places (location mdsys.sdo_geometry)');
        DB::statement('insert into spatial_places (location) values (mdsys.sdo_geometry(2001, null, mdsys.sdo_point_type(4, 7, null), null, null))');

        Schema::table('spatial_places', function (Blueprint $table): void {
            $table->spatialIndex('location');
        });

        $this->assertSame('VALID', DB::scalar(
            "select domidx_opstatus from user_indexes where table_name = 'SPATIAL_PLACES' and index_type = 'DOMAIN'"
        ));
    }

    #[Test]
    public function dropping_columns_removes_only_their_spatial_metadata(): void
    {
        Schema::create('spatial_places', function (Blueprint $table): void {
            $table->geography('location', 'point', 4326)->nullable();
            $table->geometry('outline')->nullable();
            $table->geometry('centroid')->nullable();
        });
        $this->assertSame(['CENTROID', 'LOCATION', 'OUTLINE'], $this->spatialColumns());

        Schema::table('spatial_places', function (Blueprint $table): void {
            $table->dropColumn(['location', 'outline']);
        });

        $this->assertSame(['CENTROID'], $this->spatialColumns());
    }

    #[Test]
    public function a_failed_column_drop_keeps_the_spatial_metadata(): void
    {
        Schema::create('spatial_places', function (Blueprint $table): void {
            $table->string('name');
            $table->geometry('location')->nullable();
        });

        try {
            Schema::table('spatial_places', function (Blueprint $table): void {
                $table->dropColumn(['location', 'missing_column']);
            });
            $this->fail('Dropping a missing column should fail.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('ORA-00904', $e->getMessage());
        }

        $this->assertSame(['LOCATION'], $this->spatialColumns());
    }

    #[Test]
    public function drop_if_exists_preserves_the_metadata_of_a_view(): void
    {
        DB::statement('create view spatial_places as select mdsys.sdo_geometry(2001, null, mdsys.sdo_point_type(4, 7, null), null, null) as location from dual');

        try {
            $this->insertCartesianMetadata();

            Schema::dropIfExists('spatial_places');

            $this->assertSame(['LOCATION'], $this->spatialColumns());
        } finally {
            DB::statement('drop view spatial_places');
        }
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

    #[Test]
    public function a_column_added_after_set_schema_leaves_the_connected_users_metadata_alone(): void
    {
        $this->assertOtherSchemaColumnKeepsOwnMetadata(function (): string {
            DB::connection()->setSchema($this->secondOracleUsername());

            return DB::getDefaultConnection();
        });
    }

    #[Test]
    public function a_column_added_through_the_schema_option_leaves_the_connected_users_metadata_alone(): void
    {
        $this->assertOtherSchemaColumnKeepsOwnMetadata(function (): string {
            config()->set('database.connections.oracle_reporting', $this->oracleConfig(['schema' => $this->secondOracleUsername()]));

            return 'oracle_reporting';
        });
    }

    #[Test]
    public function a_schema_switch_on_a_shared_session_keeps_the_connected_users_metadata(): void
    {
        $this->assertOtherSchemaColumnKeepsOwnMetadata(function (): string {
            config()->set('database.connections.oracle_reporting', $this->oracleConfig(['schema' => $this->secondOracleUsername()]));
            DB::connection('oracle_reporting');

            return DB::getDefaultConnection();
        });
    }

    #[Test]
    public function a_direct_schema_switch_keeps_the_connected_users_metadata(): void
    {
        $this->assertOtherSchemaColumnKeepsOwnMetadata(function (): string {
            DB::statement('alter session set current_schema = '.$this->secondOracleUsername());

            return DB::getDefaultConnection();
        });
    }

    /**
     * The connected user owns SPATIAL_PLACES.LOCATION with SRID 3857. The second user owns a table of the same
     * name, and a migration adds a LOCATION column with SRID 4326 to it through the session's current schema.
     * The connected user cannot register the second user's metadata, so its own entry must keep SRID 3857.
     *
     * @param  callable(): string  $switchToSecondSchema  returns the connection to migrate with
     */
    private function assertOtherSchemaColumnKeepsOwnMetadata(callable $switchToSecondSchema): void
    {
        $second = $this->secondOracleUsername();

        Schema::create('spatial_places', function (Blueprint $table): void {
            $table->string('name');
            $table->geometry('location', 'point', 3857)->nullable();
        });

        Schema::connection('second_connection')->create('spatial_places', function (Blueprint $table): void {
            $table->string('name');
        });
        DB::connection('second_connection')->statement('grant alter on spatial_places to '.$this->oracleUsername());

        try {
            $connection = $switchToSecondSchema();

            Schema::connection($connection)->table('spatial_places', function (Blueprint $table): void {
                $table->geography('location', 'point', 4326)->nullable();
            });

            // The cached OCI8 connection shares one session, so the default connection is switched too, and
            // USER_SDO_GEOM_METADATA can follow the current schema: read the connected user's entry by owner.
            $metadata = DB::selectOne(
                "select srid from all_sdo_geom_metadata where owner = upper(?) and table_name = 'SPATIAL_PLACES' and column_name = 'LOCATION'",
                [$this->oracleUsername()]
            );
            $addedColumn = DB::selectOne(
                "select count(*) as total from all_tab_columns where owner = upper(?) and table_name = 'SPATIAL_PLACES' and column_name = 'LOCATION'",
                [$second]
            );

            $this->assertSame('3857', (string) $metadata->srid);
            $this->assertSame(1, (int) $addedColumn->total);
        } finally {
            DB::connection()->setSchema($this->oracleUsername());
            DB::purge('oracle_reporting');
            Schema::connection('second_connection')->dropIfExists('spatial_places');
        }
    }

    private function insertCartesianMetadata(): void
    {
        DB::statement(
            "insert into mdsys.user_sdo_geom_metadata (table_name, column_name, diminfo, srid) values ('SPATIAL_PLACES', 'LOCATION', mdsys.sdo_dim_array(mdsys.sdo_dim_element('X', 0, 100, 0.005), mdsys.sdo_dim_element('Y', 0, 100, 0.005)), null)"
        );
    }

    private function spatialColumns(): array
    {
        return array_column(DB::select(
            "select column_name from mdsys.user_sdo_geom_metadata where table_name = 'SPATIAL_PLACES' order by column_name"
        ), 'column_name');
    }
}
