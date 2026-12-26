<?php

namespace Modules\Magazijn\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Models\InventoryArchiveLine;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\InventoryWorkbookReader;
use Modules\Magazijn\Services\StockCounter;
use Modules\Magazijn\Support\InventoryRow;
use Ramsey\Uuid\Uuid;

/**
 * KNX-82: the office's Inventaris.xlsx → a read-only archive of one sheet (S3) and the counts of
 * another sheet through StockCounter (S4). Reads everything and validates before it writes anything.
 */
class ImportInventaris extends Command
{
    protected $signature = 'magazijn:import-inventaris
        {path : Path of the Inventaris.xlsx on this machine}
        {--archive= : Sheet (year) to archive, e.g. 2025}
        {--counts= : Sheet (year) whose counted rows become stock counts, e.g. 2026}
        {--user= : Email of the active user who runs the import (the counts are recorded under this user)}
        {--dry-run : Read and report only; write nothing}';

    protected $description = 'Archive a year of Inventaris.xlsx and record another year as stock counts (--dry-run first)';

    private const UNMATCHED_LISTED = 50;

    public function handle(InventoryWorkbookReader $reader, StockCounter $counter): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path) || ! is_readable($path)) {
            return $this->abort("File not found: $path");
        }

        $email = trim((string) $this->option('user'));
        if ($email === '') {
            return $this->abort('The --user option is required: the email of the person running the import.');
        }
        $userModel = config('auth.providers.users.model');
        $user = $userModel::query()->where('email', $email)->where('is_active', true)->first();
        if ($user === null) {
            return $this->abort("No active user with email [$email].");
        }

        $archive = $this->year('archive');
        $counts = $this->year('counts');
        if ($archive === false || $counts === false) {
            return self::FAILURE;
        }
        if ($archive === null && $counts === null) {
            return $this->abort('Nothing to do: pass --archive=<year> and/or --counts=<year>.');
        }

        try {
            $sheets = $reader->sheetNames($path);
            foreach (array_filter([$archive, $counts]) as $year) {
                if (! in_array((string) $year, $sheets, true)) {
                    return $this->abort("Sheet [$year] not found. Sheets in the file: ".implode(', ', $sheets).'.');
                }
            }
            $archiveRows = $archive !== null ? $reader->rows($path, (string) $archive) : [];
            $countRows = $counts !== null ? $reader->rows($path, (string) $counts) : [];
        } catch (\Throwable $e) {
            return $this->abort('Cannot read the file: '.$e->getMessage());
        }

        $products = $this->productsByReference();
        $dryRun = (bool) $this->option('dry-run');

        $archiveLines = [];
        if ($archive !== null) {
            $archiveLines = $this->archiveLines($archive, $archiveRows, $products, $user->getAuthIdentifier());
        }

        $plan = $counts !== null ? $this->countPlan($counts, $countRows, $products) : null;

        $this->report($archive, $archiveRows, $archiveLines, $counts, $countRows, $plan);

        if ($dryRun) {
            $this->info('Dry run: nothing was written.');

            return self::SUCCESS;
        }

        try {
            if ($archive !== null) {
                $this->storeArchive($archiveLines);
            }
        } catch (\Throwable $e) {
            return $this->abort('Archive not stored (rolled back): '.$e->getMessage());
        }

        $recorded = 0;
        try {
            if ($plan !== null) {
                $recorded = $this->recordCounts($counter, $plan['record'], $user);
            }
        } catch (\Throwable $e) {
            return $this->abort('Counts not recorded (rolled back; the archive phase is already stored, re-run to retry): '.$e->getMessage());
        }

        $this->info('Imported. Archive lines: '.count($archiveLines).". Counts recorded: $recorded.");

        return self::SUCCESS;
    }

    private function abort(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }

    /** @return int|null|false null when the option is absent, false (already reported) when invalid */
    private function year(string $option): int|null|false
    {
        $value = $this->option($option);
        if ($value === null || $value === '') {
            return null;
        }
        if (! ctype_digit((string) $value) || strlen((string) $value) !== 4) {
            $this->error("--$option must be a four-digit year (the sheet name), got [$value].");

            return false;
        }

        return (int) $value;
    }

    /**
     * artikelnummer (lower case, trimmed) → product. Active products win over inactive ones.
     *
     * @return array<string, array{id: int, reference: string, active: bool}>
     */
    private function productsByReference(): array
    {
        $map = [];
        Product::query()->orderByDesc('is_active')->orderBy('id')->get(['id', 'reference', 'is_active'])->each(function (Product $p) use (&$map) {
            $map[mb_strtolower(trim($p->reference))] ??= ['id' => $p->id, 'reference' => trim($p->reference), 'active' => (bool) $p->is_active];
        });

        return $map;
    }

    /**
     * @param  list<InventoryRow>  $rows
     * @return list<array<string, mixed>>
     */
    private function archiveLines(int $year, array $rows, array $products, int|string $userId): array
    {
        $now = now();

        return array_map(fn (InventoryRow $r) => [
            'year' => $year,
            'sheet_row' => $r->sheetRow,
            'block' => $r->block,
            'warehouse' => $r->warehouse !== null ? mb_substr($r->warehouse, 0, 100) : null,
            'position' => $r->position !== null ? mb_substr($r->position, 0, 100) : null,
            'reference' => $r->reference !== null ? mb_substr($r->reference, 0, 100) : null,
            'description' => $r->description,
            'unit_price' => $r->unitPrice !== null ? round($r->unitPrice, 4) : null,
            'quantity' => $r->quantity !== null ? round($r->quantity, 3) : null,
            'total' => $r->total !== null ? round($r->total, 4) : null,
            'product_id' => $r->key() !== null ? ($products[$r->key()]['id'] ?? null) : null,
            'imported_by' => $userId,
            'imported_at' => $now,
        ], $rows);
    }

    /**
     * Counted rows of the sheet, summed per product. Statuses: record, skipped (already has a stock level),
     * imported (this import already recorded it), inactive; rows that match no product are listed apart.
     *
     * @param  list<InventoryRow>  $rows
     * @return array{record: list<array{product_id: int, reference: string, quantity: string, uuid: string}>, skipped: list<string>, imported: int, inactive: list<string>, unmatched: list<InventoryRow>}
     */
    private function countPlan(int $year, array $rows, array $products): array
    {
        $sums = [];
        $unmatched = [];
        foreach ($rows as $row) {
            if ($row->quantity === null) {
                continue;
            }
            $product = $row->key() !== null ? ($products[$row->key()] ?? null) : null;
            if ($product === null) {
                $unmatched[] = $row;

                continue;
            }
            $sums[$product['id']]['quantity'] = ($sums[$product['id']]['quantity'] ?? 0.0) + $row->quantity;
            $sums[$product['id']]['reference'] = $product['reference'];
            $sums[$product['id']]['active'] = $product['active'];
        }

        $plan = ['record' => [], 'skipped' => [], 'imported' => 0, 'inactive' => [], 'unmatched' => $unmatched];
        foreach ($sums as $productId => $sum) {
            $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'magazijn:import-inventaris:'.$year.':'.mb_strtolower($sum['reference']))->toString();

            if (StockCount::where('client_uuid', $uuid)->exists()) {
                $plan['imported']++;
            } elseif (StockLevel::where('product_id', $productId)->exists()) {
                $plan['skipped'][] = $sum['reference'];
            } elseif (! $sum['active']) {
                $plan['inactive'][] = $sum['reference'];
            } else {
                $plan['record'][] = ['product_id' => $productId, 'reference' => $sum['reference'], 'quantity' => number_format($sum['quantity'], 3, '.', ''), 'uuid' => $uuid];
            }
        }

        return $plan;
    }

    private function report(?int $archive, array $archiveRows, array $archiveLines, ?int $counts, array $countRows, ?array $plan): void
    {
        if ($archive !== null) {
            $outside = count(array_filter($archiveRows, fn (InventoryRow $r) => $r->block === InventoryRow::BLOCK_OUTSIDE));
            $matched = count(array_filter($archiveLines, fn (array $l) => $l['product_id'] !== null));
            $existing = InventoryArchiveLine::where('year', $archive)->whereIn('sheet_row', array_column($archiveLines, 'sheet_row'))->count();
            $this->line(sprintf('Sheet %d (archive): %d rows read (%d CAFCA, %d outside CAFCA), %d matched a product.', $archive, count($archiveRows), count($archiveRows) - $outside, $outside, $matched));
            $this->line(sprintf('Archive %d: %d lines to store (%d new, %d existing).', $archive, count($archiveLines), count($archiveLines) - $existing, $existing));
        }

        if ($counts !== null && $plan !== null) {
            $withQuantity = count(array_filter($countRows, fn (InventoryRow $r) => $r->quantity !== null));
            $this->line(sprintf('Sheet %d (counts): %d rows read, %d with quantity.', $counts, count($countRows), $withQuantity));
            $this->line(sprintf('Counts: %d to record, %d skipped (already counted), %d already imported, %d unmatched.', count($plan['record']), count($plan['skipped']), $plan['imported'], count($plan['unmatched'])));
            if ($plan['skipped'] !== []) {
                $this->line('Skipped, already counted: '.implode(', ', $plan['skipped']));
            }
            if ($plan['inactive'] !== []) {
                $this->line('Skipped, inactive product: '.implode(', ', $plan['inactive']));
            }
            if ($plan['unmatched'] !== []) {
                $listed = array_map(fn (InventoryRow $r) => sprintf('row %d %s (%s)', $r->sheetRow, $r->reference ?? $r->description, rtrim(rtrim(number_format($r->quantity, 3, '.', ''), '0'), '.')), array_slice($plan['unmatched'], 0, self::UNMATCHED_LISTED));
                $more = count($plan['unmatched']) - count($listed);
                $this->line("Unmatched rows ($counts): ".implode(', ', $listed).($more > 0 ? " … and $more more" : ''));
            }
        }
    }

    /** @param list<array<string, mixed>> $lines */
    private function storeArchive(array $lines): void
    {
        $update = ['block', 'warehouse', 'position', 'reference', 'description', 'unit_price', 'quantity', 'total', 'product_id', 'imported_by', 'imported_at'];

        DB::transaction(function () use ($lines, $update) {
            foreach (array_chunk($lines, 500) as $chunk) {
                InventoryArchiveLine::upsert($chunk, ['year', 'sheet_row'], $update);
            }
        });
    }

    /** @param list<array{product_id: int, quantity: string, uuid: string}> $records */
    private function recordCounts(StockCounter $counter, array $records, $user): int
    {
        return DB::transaction(function () use ($counter, $records, $user) {
            foreach ($records as $record) {
                $counter->record(Product::findOrFail($record['product_id']), $user, $record['quantity'], 0, $record['uuid']);
            }

            return count($records);
        });
    }
}
