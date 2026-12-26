<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $needsComplexId = ! Schema::hasColumn('fo_structures', 'complex_id');
        $needsCode = ! Schema::hasColumn('fo_structures', 'code');
        $needsHeightCm = ! Schema::hasColumn('fo_structures', 'height_cm');
        $hasUniqueIndex = collect(Schema::getIndexes('fo_structures'))
            ->contains(fn (array $index): bool => ($index['name'] ?? null) === 'fo_structures_complex_code_unique');

        if ($needsComplexId || $needsCode || $needsHeightCm || ! $hasUniqueIndex) {
            Schema::table('fo_structures', function (Blueprint $table) use ($needsComplexId, $needsCode, $needsHeightCm, $hasUniqueIndex): void {
                if ($needsComplexId) {
                    $table->foreignId('complex_id')
                        ->nullable()
                        ->after('structure_type_id')
                        ->constrained('fo_complexes')
                        ->nullOnDelete();
                }

                if ($needsCode) {
                    $table->string('code', 20)
                        ->nullable()
                        ->after('complex_id');
                }

                if ($needsHeightCm) {
                    $table->unsignedInteger('height_cm')
                        ->nullable()
                        ->after('height');
                }

                if (! $hasUniqueIndex) {
                    $table->unique(['complex_id', 'code'], 'fo_structures_complex_code_unique');
                }
            });
        }

        $this->backfillExistingStructures();
    }

    public function down(): void
    {
        $hasUniqueIndex = collect(Schema::getIndexes('fo_structures'))
            ->contains(fn (array $index): bool => ($index['name'] ?? null) === 'fo_structures_complex_code_unique');

        Schema::table('fo_structures', function (Blueprint $table) use ($hasUniqueIndex): void {
            if ($hasUniqueIndex) {
                $table->dropUnique('fo_structures_complex_code_unique');
            }

            if (Schema::hasColumn('fo_structures', 'complex_id')) {
                $table->dropConstrainedForeignId('complex_id');
            }

            $columns = array_values(array_filter(
                ['code', 'height_cm'],
                fn (string $column): bool => Schema::hasColumn('fo_structures', $column),
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }

    private function backfillExistingStructures(): void
    {
        $rows = DB::table('fo_structures')
            ->orderBy('id')
            ->get(['id', 'complex_id', 'code', 'height', 'height_cm']);

        if ($rows->isEmpty()) {
            return;
        }

        /** @var array<int, int> $maxCodeByComplex */
        $maxCodeByComplex = [];
        foreach ($rows as $row) {
            if ($row->complex_id === null || $row->code === null) {
                continue;
            }

            if (preg_match('/^P(\d+)$/', (string) $row->code, $matches) === 1) {
                $cid = (int) $row->complex_id;
                $num = (int) $matches[1];
                $maxCodeByComplex[$cid] = max($maxCodeByComplex[$cid] ?? 0, $num);
            }
        }

        $liveComplexRows = DB::table('fo_structure_terrain as st')
            ->join('fo_terrains as t', function ($join): void {
                $join->on('t.id', '=', 'st.terrain_id')
                    ->whereNull('t.deleted_at');
            })
            ->join('fo_complexes as c', function ($join): void {
                $join->on('c.id', '=', 't.complex_id')
                    ->whereNull('c.deleted_at');
            })
            ->select('st.structure_id', 't.complex_id')
            ->distinct()
            ->get();

        /** @var array<int, array<int, int>> $liveComplexesByStructure */
        $liveComplexesByStructure = [];
        foreach ($liveComplexRows as $link) {
            $sid = (int) $link->structure_id;
            $liveComplexesByStructure[$sid][] = (int) $link->complex_id;
        }

        $unresolvableComplexIds = [];
        $outOfRangeHeightIds = [];

        foreach ($rows as $row) {
            $id = (int) $row->id;
            $updates = [];

            $complexId = $row->complex_id !== null ? (int) $row->complex_id : null;
            if ($complexId === null) {
                $candidates = array_values(array_unique($liveComplexesByStructure[$id] ?? []));
                if (count($candidates) === 1) {
                    $complexId = $candidates[0];
                    $updates['complex_id'] = $complexId;
                } else {
                    $unresolvableComplexIds[] = $id;
                }
            }

            if ($complexId !== null && $row->code === null) {
                $next = ($maxCodeByComplex[$complexId] ?? 0) + 1;
                $maxCodeByComplex[$complexId] = $next;
                $updates['code'] = 'P'.$next;
            }

            if ($row->height_cm === null && $row->height !== null) {
                $height = (int) $row->height;
                if ($height >= 1 && $height <= 60) {
                    $updates['height_cm'] = $height * 100;
                } elseif ($height >= 300 && $height <= 8000) {
                    $updates['height_cm'] = $height;
                    $updates['height'] = (int) round($height / 100);
                } else {
                    $outOfRangeHeightIds[] = $id;
                }
            }

            if ($updates !== []) {
                DB::table('fo_structures')->where('id', $id)->update($updates);
            }
        }

        if ($unresolvableComplexIds !== []) {
            Log::warning('LightAtlas B3 migration: structures could not resolve a single live complex and were left with null complex_id.', [
                'structure_ids' => $unresolvableComplexIds,
            ]);
        }

        if ($outOfRangeHeightIds !== []) {
            Log::warning('LightAtlas B3 migration: structures had out-of-range height values and were left with null height_cm.', [
                'structure_ids' => $outOfRangeHeightIds,
            ]);
        }
    }
};
