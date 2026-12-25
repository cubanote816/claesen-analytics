<?php

namespace Modules\Magazijn\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Cafca\CafcaHistorySource;
use Modules\Magazijn\Cafca\HistoryChunk;
use Modules\Magazijn\Models\CafcaActivity;
use Modules\Magazijn\Models\CafcaHistoryState;
use Throwable;

/**
 * MAG-23 S5: reads CAFCA's `stock_history` (about 11 million rows) INCREMENTALLY while the mirror sync runs:
 * only the ids above the cursor, in id ranges of `chunk` ids, at most `cap` ids per run (the first run just covers
 * the first `cap` ids and the next runs resume). The cursor moves after every range, so a failure loses nothing.
 * Per article it keeps the last stock-take (with its CAFCA login and history id) and the last movement of any type.
 * Strictly read only: the source only has SELECTs.
 */
class StockHistorySync
{
    public function __construct(private readonly CafcaHistorySource $source) {}

    /** Ids per range query (config magazijn.history.chunk). */
    public static function chunkSize(): int
    {
        return max(1, (int) config('magazijn.history.chunk', 25000));
    }

    /** Most ids one run covers (config magazijn.history.cap). A range never holds more rows than ids. */
    public static function cap(): int
    {
        return max(1, (int) config('magazijn.history.cap', 500000));
    }

    /**
     * Dry run: what the next run would do. Reads only the highest id; writes nothing, not even the cursor.
     *
     * @return array{from: int, to: int, max: int, pending: int, runs: int, queries: int}
     */
    public function plan(): array
    {
        $from = (int) (CafcaHistoryState::query()->value('last_id') ?? 0);
        $max = $this->source->maxHistoryId();
        $to = min($max, $from + self::cap());

        return [
            'from' => $from,
            'to' => max($from, $to),
            'max' => $max,
            'pending' => max(0, $max - $from),
            'runs' => (int) ceil(max(0, $max - $from) / self::cap()),
            'queries' => (int) ceil(max(0, $to - $from) / self::chunkSize()),
        ];
    }

    /**
     * One run. Never throws: a failure is reported and returned, what was read before it stays saved.
     *
     * @return array{from: int, to: int, max: int, rows: int, error: ?string}
     */
    public function run(): array
    {
        $state = CafcaHistoryState::current();
        $from = $to = (int) $state->last_id;
        $max = (int) $state->max_id;
        $rows = 0;
        $error = null;

        try {
            $max = $this->source->maxHistoryId();
            $target = min($max, $from + self::cap());

            while ($to < $target) {
                $until = min($target, $to + self::chunkSize());
                $chunk = $this->source->historyChunk($to, $until);

                DB::transaction(function () use ($chunk, $state, $until, $max) {
                    $this->merge($chunk);
                    $state->forceFill(['last_id' => $until, 'max_id' => $max, 'rows_read' => $state->rows_read + $chunk->rows, 'updated_at' => now()])->save();
                });

                $rows += $chunk->rows;
                $to = $until;
            }

            $state->forceFill(['max_id' => $max, 'updated_at' => now()])->save();
        } catch (Throwable $e) {
            report($e);
            $error = mb_substr(class_basename($e).': '.$e->getMessage(), 0, 500);
        }

        return ['from' => $from, 'to' => $to, 'max' => $max, 'rows' => $rows, 'error' => $error];
    }

    /** Folds one range into the per-article rows: the newest date wins (the highest id on a tie), never the highest id alone. */
    private function merge(HistoryChunk $chunk): void
    {
        $keys = array_values(array_unique([...array_keys($chunk->movements), ...array_column($chunk->counts, 'cafcaId')]));
        if ($keys === []) {
            return;
        }

        $current = [];
        foreach (array_chunk($keys, 1000) as $part) {
            foreach (CafcaActivity::query()->whereIn('cafca_id', $part)->get() as $row) {
                $current[$row->cafca_id] = [
                    'counted_at' => $row->counted_at?->format('Y-m-d H:i:s'),
                    'counted_by' => $row->counted_by,
                    'counted_history_id' => $row->counted_history_id,
                    'last_movement_at' => $row->last_movement_at?->format('Y-m-d H:i:s'),
                ];
            }
        }

        foreach ($chunk->movements as $key => $at) {
            $at = $this->local($at);
            $current[$key] ??= ['counted_at' => null, 'counted_by' => null, 'counted_history_id' => null, 'last_movement_at' => null];
            if ($current[$key]['last_movement_at'] === null || $at > $current[$key]['last_movement_at']) {
                $current[$key]['last_movement_at'] = $at;
            }
        }

        foreach ($chunk->counts as $count) {
            $key = $count['cafcaId'];
            $at = $this->local($count['at']);
            $current[$key] ??= ['counted_at' => null, 'counted_by' => null, 'counted_history_id' => null, 'last_movement_at' => null];
            $newer = $current[$key]['counted_at'] === null
                || $at > $current[$key]['counted_at']
                || ($at === $current[$key]['counted_at'] && $count['id'] > (int) $current[$key]['counted_history_id']);
            if ($newer) {
                $current[$key] = ['counted_at' => $at, 'counted_by' => $count['by'], 'counted_history_id' => $count['id']] + $current[$key];
            }
        }

        $now = now();
        $rows = [];
        foreach ($keys as $key) {
            $rows[] = ['cafca_id' => $key, 'created_at' => $now, 'updated_at' => $now] + $current[$key];
        }
        foreach (array_chunk($rows, 500) as $part) {
            CafcaActivity::upsert($part, ['cafca_id'], ['counted_at', 'counted_by', 'counted_history_id', 'last_movement_at', 'updated_at']);
        }
    }

    /** CAFCA stores local times; ours are in the app's timezone. */
    private function local(string $at): string
    {
        return Carbon::parse($at, (string) config('magazijn.cafca_writeback.timezone', 'Europe/Brussels'))
            ->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i:s');
    }
}
