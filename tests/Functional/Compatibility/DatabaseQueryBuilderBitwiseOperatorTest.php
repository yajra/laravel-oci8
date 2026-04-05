<?php

namespace Yajra\Oci8\Tests\Functional\Compatibility;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Yajra\Oci8\Tests\TestCase;

class DatabaseQueryBuilderBitwiseOperatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('bitwise_flags', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('flags');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('bitwise_flags');

        parent::tearDown();
    }

    #[Test]
    public function test_where_supports_bitwise_operators()
    {
        foreach ($this->whereBitwiseCases() as [$operator, $values, $expected]) {
            DB::table('bitwise_flags')->truncate();
            DB::table('bitwise_flags')->insert(array_map(
                static fn (int $flags) => ['flags' => $flags],
                $values
            ));

            $results = DB::table('bitwise_flags')
                ->where('flags', $operator, 4)
                ->orderBy('id')
                ->pluck('flags')
                ->map(static fn ($flags) => (int) $flags)
                ->all();

            $this->assertSame($expected, $results, sprintf('Failed asserting where operator "%s".', $operator));
        }
    }

    #[Test]
    public function test_having_supports_bitwise_operators()
    {
        foreach ($this->havingBitwiseCases() as [$operator, $values, $expected]) {
            DB::table('bitwise_flags')->truncate();
            DB::table('bitwise_flags')->insert(array_map(
                static fn (int $flags) => ['flags' => $flags],
                $values
            ));

            $results = DB::table('bitwise_flags')
                ->select('flags')
                ->groupBy('flags')
                ->having('flags', $operator, 4)
                ->orderBy('flags')
                ->pluck('flags')
                ->map(static fn ($flags) => (int) $flags)
                ->all();

            $this->assertSame($expected, $results, sprintf('Failed asserting having operator "%s".', $operator));
        }
    }

    #[Test]
    public function test_bitwise_where_preserves_scalar_subquery_bindings(): void
    {
        DB::table('bitwise_flags')->insert([
            ['flags' => 0],
            ['flags' => 1],
            ['flags' => 4],
            ['flags' => 5],
            ['flags' => 8],
        ]);

        $subquery = DB::table('bitwise_flags as masks')
            ->select('masks.flags')
            ->whereColumn('masks.id', 'bitwise_flags.id')
            ->where('masks.flags', '>=', 1);

        $cases = [
            '|' => [1, 4, 5],
            ($this->isPgsql() ? '#' : '^') => [1, 5],
        ];

        if (DB::connection()->getDriverName() === 'oracle') {
            $cases['#'] = [1, 5];
            $cases['&~'] = [1, 5];
        }

        foreach ($cases as $operator => $expected) {
            $results = DB::table('bitwise_flags')
                ->where('flags', '>=', 0)
                ->where($subquery, $operator, 4)
                ->where('flags', '<', 8)
                ->orderBy('flags')
                ->pluck('flags')
                ->map(static fn ($flags) => (int) $flags)
                ->all();

            $this->assertSame($expected, $results, sprintf('Failed asserting scalar subquery operator "%s".', $operator));
        }
    }

    #[Test]
    public function test_bitwise_shifts_apply_to_the_entire_raw_operand(): void
    {
        DB::table('bitwise_flags')->insert([
            ['flags' => 1],
            ['flags' => 2],
            ['flags' => 5],
        ]);

        foreach (['<<' => [2, 5], '>>' => [5]] as $operator => $expected) {
            $results = DB::table('bitwise_flags')
                ->where(DB::raw('flags - 1'), $operator, 2)
                ->orderBy('flags')
                ->pluck('flags')
                ->map(static fn ($flags) => (int) $flags)
                ->all();

            $this->assertSame($expected, $results, sprintf('Failed asserting raw operand for "%s".', $operator));
        }
    }

    #[Test]
    public function test_oracle_bitwise_predicates_truncate_fractional_left_operands(): void
    {
        if (DB::connection()->getDriverName() !== 'oracle') {
            $this->markTestSkipped('This test covers Oracle NUMBER operand truncation.');
        }

        DB::table('bitwise_flags')->insert([
            ['flags' => 4],
            ['flags' => 5],
        ]);

        $operand = DB::raw('flags + 0.5');

        $filtered = DB::table('bitwise_flags')
            ->where($operand, '^', 4)
            ->orderBy('flags')
            ->pluck('flags')
            ->map(static fn ($flags) => (int) $flags)
            ->all();

        $grouped = DB::table('bitwise_flags')
            ->select('flags')
            ->groupBy('flags')
            ->having($operand, '&~', 4)
            ->orderBy('flags')
            ->pluck('flags')
            ->map(static fn ($flags) => (int) $flags)
            ->all();

        $this->assertSame([5], $filtered);
        $this->assertSame([5], $grouped);
    }

    #[Test]
    public function test_bitwise_where_accepts_a_scalar_subquery_as_the_right_operand(): void
    {
        DB::table('bitwise_flags')->insert([['flags' => 1], ['flags' => 4], ['flags' => 5], ['flags' => 6]]);

        foreach ([['&', 4, [4, 5]], ['<<', 1, [1, 4, 5]], ['<<', 99, []]] as [$operator, $value, $expected]) {
            $operand = DB::table('bitwise_flags')->select('flags')->where('flags', $value);
            $query = DB::table('bitwise_flags')->where('flags', '>', 0);

            if ($this->isPgsql()) {
                // Laravel's whereSub skips PostgreSQL's bitwise boolean cast.
                $query->where('flags', $operator, DB::raw('('.$operand->toSql().')'))
                    ->addBinding($operand->getBindings());
            } else {
                $query->where('flags', $operator, $operand);
            }

            $results = $query->where('flags', '<', 6)->orderBy('flags')->pluck('flags')
                ->map(static fn ($flags) => (int) $flags)->all();

            $this->assertSame($expected, $results, "Operator $operator with operand $value");
        }
    }

    #[Test]
    public function test_left_shifts_filter_rows_and_groups(): void
    {
        DB::table('bitwise_flags')->insert([['flags' => -1], ['flags' => 0], ['flags' => 1]]);

        // Stay within the integer width on PostgreSQL. MariaDB shifts all bits
        // out at 64 bits, while Oracle tests nonzero values without a fixed width.
        $cases = [0 => [-1, 1], 30 => [-1, 1]];

        if (! $this->isPgsql()) {
            $cases[1000] = $this->isMariaDb() ? [] : [-1, 1];
        }

        foreach ($cases as $count => $expected) {
            $rows = DB::table('bitwise_flags')->where('flags', '<<', $count);
            $groups = DB::table('bitwise_flags')->select('flags')->groupBy('flags')->having('flags', '<<', (string) $count);

            foreach ([$rows, $groups] as $query) {
                $results = $query->orderBy('flags')->pluck('flags')->map(static fn ($flags) => (int) $flags)->all();

                $this->assertSame($expected, $results, "Shift count: $count");
            }
        }
    }

    #[Test]
    public function test_oracle_right_shift_compares_counts_numerically(): void
    {
        if (DB::connection()->getDriverName() !== 'oracle') {
            $this->markTestSkipped('This test covers Oracle shift count coercion.');
        }

        DB::table('bitwise_flags')->insert([
            ['flags' => -1],
            ['flags' => 0],
            ['flags' => 1],
            ['flags' => 16],
        ]);

        foreach ([4, '4', 1000, '1000'] as $count) {
            $results = DB::table('bitwise_flags')
                ->where('flags', '>>', $count)
                ->orderBy('flags')
                ->pluck('flags')
                ->map(static fn ($flags) => (int) $flags)
                ->all();

            $expected = (int) $count === 4 ? [-1, 16] : [-1];
            $this->assertSame($expected, $results, 'Shift count: '.var_export($count, true));
        }
    }

    protected function whereBitwiseCases(): array
    {
        return [
            ['&', [1, 4, 5, 8], [4, 5]],
            ['|', [0, 1, 4], [0, 1, 4]],
            [$this->isPgsql() ? '#' : '^', [0, 1, 4], [0, 1]],
            ['<<', [0, 1, 4], [1, 4]],
            ['>>', [0, 1, 8, 16], [16]],
        ];
    }

    protected function havingBitwiseCases(): array
    {
        return [
            ['&', [1, 4, 4, 5, 8], [4, 5]],
            ['|', [0, 0, 1, 4], [0, 1, 4]],
            [$this->isPgsql() ? '#' : '^', [0, 0, 1, 4, 4], [0, 1]],
            ['<<', [0, 0, 1, 4, 4], [1, 4]],
            ['>>', [0, 1, 8, 16, 16], [16]],
        ];
    }
}
