<?php

namespace Modules\Magazijn\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\CandidateMatcher;
use Modules\Magazijn\Services\CandidateRegistry;
use Modules\Magazijn\Services\InventoryWorkbookReader;
use Modules\Magazijn\Support\InventoryRow;
use Ramsey\Uuid\Uuid;

/**
 * MAG-11 S6: the initial load of the candidates — the articles of the office's Inventaris.xlsx (sheets 2025
 * and 2026) that CAFCA does not know. One candidate per distinct article (artikelnummer, else description),
 * idempotent: an article that was already imported is never touched again. Only writes our own MySQL tables.
 * `--sheet=2026` reads only that sheet: its articles, its locations and its quantities (no fallback to 2025).
 */
class ImportCandidates extends Command
{
    protected $signature = 'magazijn:import-candidates
        {path : Path of the Inventaris.xlsx on this machine}
        {--user= : Email of the active user the candidates are reported under}
        {--sheet= : Read only this sheet (2025 or 2026); default both}
        {--dry-run : Read and report only; write nothing}';

    protected $description = 'Load the articles of Inventaris.xlsx that are not in CAFCA as candidates (--dry-run first)';

    private const SHEETS = [2025, 2026];

    public function handle(InventoryWorkbookReader $reader, CandidateRegistry $registry, CandidateMatcher $matcher): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path) || ! is_readable($path)) {
            return $this->abort("File not found: $path");
        }

        $only = $this->option('sheet');
        if ($only !== null && ! in_array((int) $only, self::SHEETS, true)) {
            return $this->abort('The --sheet option must be 2025 or 2026.');
        }
        $years = $only === null ? self::SHEETS : [(int) $only];

        $email = trim((string) $this->option('user'));
        if ($email === '') {
            return $this->abort('The --user option is required: the email of the person the candidates are reported under.');
        }
        $userModel = config('auth.providers.users.model');
        $user = $userModel::query()->where('email', $email)->where('is_active', true)->first();
        if ($user === null) {
            return $this->abort("No active user with email [$email].");
        }

        try {
            $sheets = $reader->sheetNames($path);
            foreach ($years as $year) {
                if (! in_array((string) $year, $sheets, true)) {
                    return $this->abort("Sheet [$year] not found. Sheets in the file: ".implode(', ', $sheets).'.');
                }
            }
            $rows = [2025 => [], 2026 => []];
            foreach ($years as $year) {
                $rows[$year] = $reader->rows($path, (string) $year);
            }
        } catch (\Throwable $e) {
            return $this->abort('Cannot read the file: '.$e->getMessage());
        }

        $articles = $this->articles($rows);
        $plan = $this->plan($articles);

        if ($only === null) {
            $this->line(sprintf('Sheets read: 2025 (%d rows), 2026 (%d rows).', count($rows[2025]), count($rows[2026])));
            $this->line(sprintf('Articles not in CAFCA: %d (%d counted in 2026, %d only in 2025).', count($articles), count(array_filter($articles, fn (array $a) => $a['2026'] !== null)), count(array_filter($articles, fn (array $a) => $a['2026'] === null))));
        } else {
            $this->line(sprintf('Sheets read: %d (%d rows).', $years[0], count($rows[$years[0]])));
            $this->line(sprintf('Articles not in CAFCA: %d (%d with a quantity).', count($articles), count(array_filter($articles, fn (array $a) => ($a[$years[0]]['quantity'] ?? null) !== null))));
        }
        $this->line(sprintf('Candidates: %d to create, %d already imported.', count($plan['create']), count($articles) - count($plan['create'])));
        $counted = static fn (?int $year): int => count(array_filter($plan['create'], static fn (array $a) => $a['count'] !== null && ($year === null || $a['count']['year'] === $year)));
        $this->line(sprintf('Counts: %d to record (%d from 2026, %d from 2025).', $counted(null), $counted(2026), $counted(2025)));

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing was written.');

            return self::SUCCESS;
        }

        try {
            $created = DB::transaction(fn () => $this->store($plan['create'], $user, $registry));
        } catch (\Throwable $e) {
            return $this->abort('Nothing imported (rolled back): '.$e->getMessage());
        }

        foreach ($created['candidates'] as $candidate) {
            $matcher->refresh($candidate);
        }

        $this->info("Imported. Candidates created: {$created['created']}. Counts recorded: {$created['counts']}.");

        return self::SUCCESS;
    }

    private function abort(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }

    /**
     * The distinct articles of both sheets that CAFCA does not have, in sheet order (2026 first).
     *
     * @param  array<int, list<InventoryRow>>  $rows
     * @return array<string, array{key: string, 2025: ?array<string, mixed>, 2026: ?array<string, mixed>}>
     */
    private function articles(array $rows): array
    {
        $products = $this->references();
        $articles = [];

        foreach ([2026, 2025] as $year) {
            foreach ($rows[$year] as $row) {
                $key = $this->key($row);
                if ($key === null || ($row->key() !== null && isset($products[$row->key()]))) {
                    continue; // CAFCA has it (or there is nothing to identify it by)
                }

                $articles[$key] ??= ['key' => $key, 2025 => null, 2026 => null];
                $entry = &$articles[$key][$year];
                if ($entry === null) {
                    $entry = ['row' => $row, 'quantity' => $row->quantity];
                } elseif ($row->quantity !== null) {
                    $entry['quantity'] = ($entry['quantity'] ?? 0.0) + $row->quantity; // the same article twice in one sheet
                }
                unset($entry);
            }
        }

        return $articles;
    }

    /**
     * @param  array<string, array<string, mixed>>  $articles
     * @return array{create: list<array<string, mixed>>}
     */
    private function plan(array $articles): array
    {
        $create = [];
        foreach ($articles as $key => $article) {
            $current = $article[2026] ?? $article[2025];
            $source = $article[2026] !== null ? 'inventaris_2026' : 'inventaris_2025';
            if (Candidate::where('import_key', $key)->whereIn('source', ['inventaris_2025', 'inventaris_2026'])->exists()) {
                continue; // already imported (whichever sheet it came from the first time)
            }

            // The location comes from 2025 when that sheet has one for the article, else from 2026
            $place = collect([$article[2025]['row'] ?? null, $article[2026]['row'] ?? null])->first(fn (?InventoryRow $r) => $r !== null && ($r->warehouse !== null || $r->position !== null));

            $count = null;
            if (($article[2026]['quantity'] ?? null) !== null) {
                $count = ['year' => 2026, 'quantity' => $article[2026]['quantity'], 'note' => null];
            } elseif (($article[2025]['quantity'] ?? null) !== null) {
                $count = ['year' => 2025, 'quantity' => $article[2025]['quantity'], 'note' => 'Inventaris 2025 (niet geteld in 2026)'];
            }

            $create[] = ['key' => $key, 'source' => $source, 'row' => $current['row'], 'place' => $place, 'count' => $count];
        }

        return ['create' => $create];
    }

    /**
     * @param  list<array<string, mixed>>  $create
     * @return array{created: int, counts: int, candidates: list<Candidate>}
     */
    private function store(array $create, $user, CandidateRegistry $registry): array
    {
        $candidates = [];
        $counts = 0;

        foreach ($create as $item) {
            /** @var InventoryRow $row */
            $row = $item['row'];
            /** @var InventoryRow|null $place */
            $place = $item['place'];

            $candidate = Candidate::create([
                'description' => $row->description ?? $row->reference,
                'supplier_reference' => $row->reference !== null ? mb_substr($row->reference, 0, 100) : null,
                'warehouse' => $place?->warehouse !== null ? mb_substr($place->warehouse, 0, 50) : null,
                'position' => $place?->position !== null ? mb_substr($place->position, 0, 100) : null,
                'status' => Candidate::PENDING,
                'reported_by' => $user->getAuthIdentifier(),
                'source' => $item['source'],
                'source_row' => $row->sheetRow,
                'import_key' => $item['key'],
            ]);

            if ($item['count'] !== null) {
                $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'magazijn:import-candidates:'.$item['source'].':'.$item['key'])->toString();
                if (! CandidateCount::where('client_uuid', $uuid)->exists()) {
                    $registry->count($candidate, $user, number_format($item['count']['quantity'], 3, '.', ''), $uuid, $item['count']['note']);
                    $counts++;
                }
            }

            $candidates[] = $candidate;
        }

        return ['created' => count($candidates), 'counts' => $counts, 'candidates' => $candidates];
    }

    /** artikelnummer (lower case, trimmed) of every product of the mirror, active or not. @return array<string, true> */
    private function references(): array
    {
        $map = [];
        Product::query()->pluck('reference')->each(function (string $reference) use (&$map) {
            $map[mb_strtolower(trim($reference))] = true;
        });

        return $map;
    }

    /** artikelnummer, else the description ("d:" + lower case, single spaces); null when the row has neither. */
    private function key(InventoryRow $row): ?string
    {
        if ($row->key() !== null) {
            return $row->key();
        }
        if ($row->description === null) {
            return null;
        }

        return 'd:'.mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($row->description)));
    }
}
