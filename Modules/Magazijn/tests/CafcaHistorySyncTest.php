<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Cafca\CafcaHistorySource;
use Modules\Magazijn\Cafca\CafcaProductSource;
use Modules\Magazijn\Cafca\HistoryChunk;
use Modules\Magazijn\Models\CafcaActivity;
use Modules\Magazijn\Models\SyncRun;
use Modules\Magazijn\Services\ProductMirror;
use Tests\TestCase;

/**
 * MAG-23 S5: the mirror sync also reads CAFCA's `stock_history`, incrementally, in id ranges, with a cap per run.
 * Strictly read only. The fake CAFCA already has row 100 (stock-take of 10001-1 by HG) and 120 (movement of 10008-1).
 */
class CafcaHistorySyncTest extends TestCase
{
    use RefreshDatabase;
    use WritesToFakeCafca;

    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
        config(['magazijn.history.enabled' => true]);
    }

    // Off by default: the first production runs read ~11M rows, so IT switches it on (MAGAZIJN_HISTORY_ENABLED)
    // only after checking the stock_history index; until then the sync never touches stock_history.
    public function test_the_history_read_is_off_by_default_and_then_never_touches_stock_history(): void
    {
        $defaults = require base_path('Modules/Magazijn/config/config.php');
        $this->assertFalse($defaults['history']['enabled'] ?? true, 'MAGAZIJN_HISTORY_ENABLED must default to off');
        config(['magazijn.history.enabled' => false]);

        $reads = $this->reads(fn () => app(ProductMirror::class)->sync());

        $this->assertSame([], array_values(array_filter($reads, fn (array $read) => str_contains(strtolower($read[0]), 'stock_history'))));
        $this->assertSame(0, CafcaActivity::count());
    }

    /** Statements (sql + bindings) that reached the module's CAFCA read connection while $work runs. @return list<array{0: string, 1: array}> */
    private function reads(callable $work): array
    {
        $seen = [];
        DB::listen(function ($query) use (&$seen) {
            if ($query->connectionName === 'magazijn_cafca') {
                $seen[] = [$query->sql, $query->bindings];
            }
        });
        $work();

        return $seen;
    }

    /** The `id > ? and id <= ?` ranges of the row queries, in order. @return list<array{0: int, 1: int}> */
    private function ranges(array $reads): array
    {
        $ranges = [];
        foreach ($reads as [$sql, $bindings]) {
            if (str_contains($sql, 'group by')) {
                $ranges[] = [(int) $bindings[0], (int) $bindings[1]];
            }
        }

        return $ranges;
    }

    private function filler(int $from, int $to): void
    {
        for ($id = $from; $id <= $to; $id++) {
            FakeCafca::history(['id' => $id, 'art_id' => 10006, 'source' => 1, 'date' => '2026-11-'.str_pad((string) (($id % 28) + 1), 2, '0', STR_PAD_LEFT).' 08:00:00']);
        }
    }

    public function test_the_first_sync_keeps_the_last_cafca_count_and_the_last_movement_per_product(): void
    {
        app(ProductMirror::class)->sync();

        $led = CafcaActivity::firstWhere('cafca_id', '10001-1');
        $this->assertSame(['2026-12-01 09:00:00', 'HG', 100, '2026-12-01 09:00:00'], [$led->counted_at->format('Y-m-d H:i:s'), $led->counted_by, $led->counted_history_id, $led->last_movement_at->format('Y-m-d H:i:s')]);

        $cable = CafcaActivity::firstWhere('cafca_id', '10008-1');
        $this->assertNull($cable->counted_at);
        $this->assertSame('2026-12-02 10:00:00', $cable->last_movement_at->format('Y-m-d H:i:s'));
        $this->assertSame(2, CafcaActivity::count());
    }

    public function test_the_login_is_user_then_user_crea_trimmed_and_the_newest_date_wins_not_the_highest_id(): void
    {
        FakeCafca::history(['id' => 300, 'art_id' => 10015, 'source' => 11, 'date' => '2026-12-10 09:00:00', 'user' => ' AA ', 'user_crea' => 'ZZ']);
        FakeCafca::history(['id' => 301, 'art_id' => 10015, 'source' => 11, 'date' => '2026-12-05 09:00:00', 'user' => 'BB']);
        FakeCafca::history(['id' => 302, 'art_id' => 10016, 'source' => 11, 'date' => '2026-12-06 09:00:00', 'user' => null, 'user_crea' => 'CC']);
        FakeCafca::history(['id' => 303, 'art_id' => 10016, 'source' => 3, 'date' => '2026-12-20 09:00:00', 'user' => 'DD']);

        app(ProductMirror::class)->sync();

        $this->assertSame(['AA', 300, '2026-12-10 09:00:00'], $this->activity('10015-1'));
        $this->assertSame(['CC', 302, '2026-12-20 09:00:00'], $this->activity('10016-1'), 'a movement of another source is no count, but it is the last movement');
    }

    /** @return array{0: ?string, 1: ?int, 2: ?string} login, count history id, last movement */
    private function activity(string $cafcaId): array
    {
        $row = CafcaActivity::firstWhere('cafca_id', $cafcaId);

        return [$row->counted_by, $row->counted_history_id, $row->last_movement_at->format('Y-m-d H:i:s')];
    }

    public function test_a_run_never_reads_more_than_the_cap_resumes_and_reads_no_row_twice(): void
    {
        $this->filler(1, 90); // plus rows 100 and 120: 92 rows in total
        config(['magazijn.history.chunk' => 15, 'magazijn.history.cap' => 40]);

        $all = [];
        foreach ([[[0, 15], [15, 30], [30, 40]], [[40, 55], [55, 70], [70, 80]], [[80, 95], [95, 110], [110, 120]], []] as $expected) {
            $reads = $this->reads(fn () => app(ProductMirror::class)->sync());
            $ranges = $this->ranges($reads);
            $this->assertSame($expected, $ranges);
            array_push($all, ...$ranges);
        }

        // contiguous and disjoint from 0 to the highest id: no id range is read twice
        $this->assertSame(0, $all[0][0]);
        $this->assertSame(120, end($all)[1]);
        foreach ($all as $i => $range) {
            $this->assertTrue($i === 0 || $all[$i - 1][1] === $range[0], 'the ranges follow each other');
        }

        $rows = SyncRun::orderBy('id')->pluck('history_rows')->map(fn ($n) => (int) $n)->all();
        $this->assertSame([40, 40, 12, 0], $rows, 'rows read per run, never above the cap, 92 in total');
        $this->assertSame(92, array_sum($rows));
        $this->assertSame(120, (int) DB::table('magazijn_cafca_history_state')->value('last_id'));
    }

    public function test_every_statement_sent_to_cafca_is_a_select(): void
    {
        $this->filler(1, 20);
        config(['magazijn.history.chunk' => 8, 'magazijn.history.cap' => 1000]);
        $before = $this->snapshot();

        $reads = $this->reads(fn () => app(ProductMirror::class)->sync());

        $this->assertNotEmpty($reads);
        foreach ($reads as [$sql]) {
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse($this->writeConnectionWasCreated());
    }

    public function test_the_next_run_reads_only_the_new_rows_and_updates_the_product(): void
    {
        app(ProductMirror::class)->sync();
        FakeCafca::history(['id' => 400, 'art_id' => 10001, 'source' => 11, 'date' => '2026-12-20 11:00:00', 'user' => 'JP']);
        FakeCafca::history(['id' => 401, 'art_id' => 10001, 'source' => 2, 'date' => '2026-12-21 11:00:00', 'user' => 'JP']);

        $reads = $this->reads(fn () => app(ProductMirror::class)->sync());

        $this->assertSame([[120, 401]], $this->ranges($reads));
        $this->assertSame(['JP', 400, '2026-12-21 11:00:00'], $this->activity('10001-1'));
        $this->assertSame(401, (int) SyncRun::latest('id')->first()->history_to_id);
    }

    public function test_the_run_reports_where_it_got_to(): void
    {
        $this->filler(1, 90);
        config(['magazijn.history.chunk' => 15, 'magazijn.history.cap' => 40]);

        $run = app(ProductMirror::class)->sync();

        $this->assertSame([0, 40, 120, 40], [(int) $run->history_from_id, (int) $run->history_to_id, (int) $run->history_max_id, (int) $run->history_rows]);

        $this->artisan('magazijn:sync')
            ->expectsOutputToContain('Historial: ids 40–80 de 120')
            ->assertSuccessful();
    }

    public function test_dry_run_reports_the_plan_and_changes_nothing(): void
    {
        $this->filler(1, 90);
        config(['magazijn.history.chunk' => 15, 'magazijn.history.cap' => 40]);
        $before = $this->snapshot();

        $reads = $this->reads(function () {
            $this->artisan('magazijn:sync', ['--dry-run' => true])
                ->expectsOutputToContain('Historial (simulación): ids 0–40 de 120')
                ->expectsOutputToContain('3 ejecuciones')
                ->assertSuccessful();
        });

        $this->assertCount(1, $reads, 'only the SELECT of the highest id');
        $this->assertMatchesRegularExpression('/^select max\(/i', $reads[0][0]);
        $this->assertSame(0, SyncRun::count());
        $this->assertSame(0, CafcaActivity::count());
        $this->assertSame(0, DB::table('magazijn_products')->count());
        $this->assertSame(0, (int) DB::table('magazijn_cafca_history_state')->value('last_id'));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_failing_chunk_keeps_what_was_done_and_does_not_fail_the_product_copy(): void
    {
        $real = app(CafcaProductSource::class);
        $this->filler(1, 30);
        config(['magazijn.history.chunk' => 10, 'magazijn.history.cap' => 1000]);
        $failing = new class($real) implements CafcaHistorySource, CafcaProductSource
        {
            public int $chunks = 0;

            public function __construct(private CafcaProductSource&CafcaHistorySource $inner) {}

            public function all(): iterable
            {
                return $this->inner->all();
            }

            public function findByBarcodes(array $barcodes): array
            {
                return $this->inner->findByBarcodes($barcodes);
            }

            public function search(string $term, int $limit): array
            {
                return $this->inner->search($term, $limit);
            }

            public function maxHistoryId(): int
            {
                return $this->inner->maxHistoryId();
            }

            public function historyChunk(int $afterId, int $untilId): HistoryChunk
            {
                if (++$this->chunks === 2) {
                    throw new \RuntimeException('CAFCA gone');
                }

                return $this->inner->historyChunk($afterId, $untilId);
            }
        };
        $this->app->instance(CafcaProductSource::class, $failing);
        $this->app->forgetInstance(ProductMirror::class);

        $run = app(ProductMirror::class)->sync();

        $this->assertSame('ok', $run->status);
        $this->assertStringContainsString('CAFCA gone', (string) $run->error);
        $this->assertSame(10, (int) DB::table('magazijn_cafca_history_state')->value('last_id'), 'the first chunk is kept');

        // next run resumes at 10
        $this->app->instance(CafcaProductSource::class, $real);
        $this->app->forgetInstance(ProductMirror::class);
        $reads = $this->reads(fn () => app(ProductMirror::class)->sync());
        $this->assertSame([10, 20], $this->ranges($reads)[0]);
    }

    public function test_a_source_without_history_is_still_synced(): void
    {
        $this->app->instance(CafcaProductSource::class, new class implements CafcaProductSource
        {
            public function all(): iterable
            {
                return [];
            }

            public function findByBarcodes(array $barcodes): array
            {
                return [];
            }

            public function search(string $term, int $limit): array
            {
                return [];
            }
        });
        $this->app->forgetInstance(ProductMirror::class);

        $run = app(ProductMirror::class)->sync();

        $this->assertNull($run->history_rows);
        $this->assertSame(0, CafcaActivity::count());
    }

    public function test_the_command_help_documents_the_dry_run_option(): void
    {
        $this->assertArrayHasKey('dry-run', Artisan::all()['magazijn:sync']->getDefinition()->getOptions());
    }
}
