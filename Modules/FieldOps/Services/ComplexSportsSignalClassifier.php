<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Support\Str;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Support\ComplexSportsSignal;
use Modules\FieldOps\Support\ComplexSportsSignalLinks as Link;
use Modules\FieldOps\Support\SportsSignalGroup;
use Modules\FieldOps\Support\SportsSignalReport;
use Modules\Intelligence\Models\MirrorRelationGroupMember;
use Modules\Performance\Models\Mirror\MirrorProject;

/**
 * CLA-911 (019 phase 2, PR4) — proposes, per complex, whether the ERP signals
 * say «sports facility»: a group A–G and a reason code.
 *
 * Reads ONLY local tables (fo_complexes, fo_clients and the ERP mirror
 * `intelligence_mirror_projects` / `intelligence_mirror_relation_group_members`).
 * It never queries the ERP (`sqlsrv`), never writes, and never looks at the
 * complex name: «Bosuilstadion» with only non-sports projects is group C.
 *
 * ERP signals (docs: mailbox 019):
 *  - `project.type` 4 and 5 = sports; 0 = UNCLASSIFIED (not «Industrie»: it is
 *    neither sports nor non-sports); every other type = non-sports.
 *  - `project.customer_type` 2 ≈ club; 0 / empty = unclassified.
 *  - Client groups 102–106 (tennis, football, hockey, korfball, national football) = clubs.
 *
 * Linking a project to a complex, strongest first (the first that matches wins
 * for that project):
 *  1. `address_seq`: same client and `project_address_seq_nr` = `delivery_seq_nr`.
 *  2. `address_text`: the project's free-text site address contains the street
 *     of one or more complexes of the same client (case, accents and
 *     punctuation ignored; the whole house number must match).
 *  3. `single_complex`: the client has exactly one complex.
 *
 * Groups, applied in this order (the first that holds wins):
 *  A  a sports project is linked to the complex.
 *  B  the client is a club: it is in a club group, or MORE THAN HALF of its
 *     projects with a known customer type are customer_type 2 («majority, not
 *     just one»: a contractor with a single club project is not a club).
 *  C  projects are linked to the complex and every classified one is non-sports.
 *  D  the client has classified projects and all are sports.
 *  E  the client has classified projects and all are non-sports.
 *  F  the client has projects but none of the above (mixed, or only unclassified), no link.
 * Unclassified projects (type 0 / empty) are NO DATA: they never block C, D or E
 * (CLA-922, owner decision 2026-12-31: «Ignore type 0, treat it as no data»).
 *  G  no ERP data for the client.
 * A, B, D = sports confirmed; C, E = «Por revisar», never hidden by this
 * classifier; F, G = sports by default (see SportsSignalGroup::proposedMark()).
 */
class ComplexSportsSignalClassifier
{
    /** project.type values that mean sports lighting. */
    public const SPORTS_PROJECT_TYPES = [4, 5];

    /** project.type 0 = unclassified in the ERP. */
    public const UNCLASSIFIED_PROJECT_TYPE = 0;

    /** project.customer_type 2 ≈ club. */
    public const CLUB_CUSTOMER_TYPE = 2;

    /** relation_groups.id: tennis, football, hockey, korfball, national football clubs. */
    public const CLUB_GROUP_IDS = [102, 103, 104, 105, 106];

    /** Streets shorter than this (after normalising) are too generic to link by text. */
    private const MIN_STREET_LENGTH = 4;

    public function classify(): SportsSignalReport
    {
        $clients = FoClient::withTrashed()->get(['id', 'name', 'relation_id'])->keyBy('id');
        $clientIdByRelation = [];
        foreach ($clients as $client) {
            if ($client->relation_id !== null) {
                $clientIdByRelation[(int) $client->relation_id] = $client->id;
            }
        }

        $complexes = Complex::query()->orderBy('id')
            ->get(['id', 'client_id', 'relation_id', 'delivery_seq_nr', 'name', 'street']);

        // Index complexes: per client, and by (relation, seq) for the seq link.
        $complexesByClient = [];
        $bySeq = [];
        foreach ($complexes as $complex) {
            if ($complex->client_id === null || ! $clients->has($complex->client_id)) {
                continue;
            }
            $complexesByClient[$complex->client_id][] = $complex;
            $relationId = $complex->relation_id ?? $clients[$complex->client_id]->relation_id;
            if ($relationId !== null && $complex->delivery_seq_nr !== null) {
                $bySeq[(int) $relationId.':'.(int) $complex->delivery_seq_nr] = $complex->id;
            }
        }

        $streets = [];
        foreach ($complexesByClient as $clientId => $list) {
            foreach ($list as $complex) {
                $street = $this->normalize((string) $complex->street);
                if (strlen($street) >= self::MIN_STREET_LENGTH) {
                    $streets[$clientId][$complex->id] = ' '.$street.' ';
                }
            }
        }

        $clubRelations = array_flip(
            MirrorRelationGroupMember::query()
                ->whereIn('group_id', self::CLUB_GROUP_IDS)
                ->pluck('relation_id')
                ->map(fn ($id) => (int) $id)
                ->all()
        );

        $stats = [
            'total' => 0,
            'linked' => array_fill_keys([Link::ADDRESS_SEQ, Link::ADDRESS_TEXT, Link::SINGLE_COMPLEX], 0),
            'unlinked' => 0,
            'no_client' => 0,
            'type_unclassified' => 0,
            'customer_type_unclassified' => 0,
        ];
        $clientAgg = [];   // clientId => counters over ALL the client's projects
        $complexAgg = [];  // complexId => counters over the projects linked to it

        $projects = MirrorProject::query()
            ->select(['id', 'relation_id', 'project_address_seq_nr', 'customer_type', 'project_address_text', 'type'])
            ->cursor();

        foreach ($projects as $project) {
            $stats['total']++;
            $kind = $this->kindOf($project->type);
            if ($kind === 'unclassified') {
                $stats['type_unclassified']++;
            }
            $customerType = (int) $project->customer_type;
            if ($customerType === 0) {
                $stats['customer_type_unclassified']++;
            }

            $clientId = $project->relation_id !== null ? ($clientIdByRelation[(int) $project->relation_id] ?? null) : null;
            if ($clientId === null) {
                $stats['no_client']++;

                continue;
            }

            $agg = &$clientAgg[$clientId];
            $agg ??= $this->emptyCounters() + ['customer_known' => 0, 'customer_club' => 0];
            $agg['total']++;
            $agg[$kind]++;
            if ($customerType !== 0) {
                $agg['customer_known']++;
                if ($customerType === self::CLUB_CUSTOMER_TYPE) {
                    $agg['customer_club']++;
                }
            }
            unset($agg);

            [$method, $linkedIds] = $this->link($project, $clientId, $bySeq, $streets, $complexesByClient);
            if ($method === null) {
                $stats['unlinked']++;

                continue;
            }
            $stats['linked'][$method]++;
            foreach ($linkedIds as $complexId) {
                $cagg = &$complexAgg[$complexId];
                $cagg ??= $this->emptyCounters() + ['link' => Link::NONE];
                $cagg['total']++;
                $cagg[$kind]++;
                $cagg['link'] = $this->strongest($cagg['link'], $method);
                unset($cagg);
            }
        }

        $signals = [];
        foreach ($complexes as $complex) {
            $client = $complex->client_id !== null ? $clients->get($complex->client_id) : null;
            $cp = $complexAgg[$complex->id] ?? null;
            $cl = $client !== null ? ($clientAgg[$client->id] ?? null) : null;
            [$group, $reason] = $this->decide(
                $client?->relation_id !== null && isset($clubRelations[(int) $client->relation_id]),
                $cp,
                $cl,
            );

            $signals[] = new ComplexSportsSignal(
                complexId: $complex->id,
                complexName: $complex->name,
                clientId: $client?->id,
                clientName: $client?->name,
                group: $group,
                reason: $reason,
                link: $cp['link'] ?? Link::NONE,
            );
        }

        return new SportsSignalReport($signals, $stats);
    }

    /**
     * @param  array<string, int>|null  $cp  counters of the projects linked to this complex
     * @param  array<string, int>|null  $cl  counters of all the client's projects
     * @return array{0: SportsSignalGroup, 1: string}
     */
    private function decide(bool $clientInClubGroup, ?array $cp, ?array $cl): array
    {
        if (($cp['sports'] ?? 0) > 0) {
            return [SportsSignalGroup::A, 'sports_project_at_complex'];
        }

        if ($clientInClubGroup) {
            return [SportsSignalGroup::B, 'client_in_club_group'];
        }
        if ($cl !== null && $cl['customer_known'] > 0 && $cl['customer_club'] * 2 > $cl['customer_known']) {
            return [SportsSignalGroup::B, 'client_club_customer_type_majority'];
        }

        // CLA-922: unclassified projects are no data, so only classified ones count.
        if ($cp !== null && $cp['non_sports'] > 0 && $cp['sports'] === 0) {
            return [SportsSignalGroup::C, 'only_non_sports_projects_at_complex'];
        }

        $clientClassified = $cl !== null ? $cl['sports'] + $cl['non_sports'] : 0;
        if ($clientClassified > 0 && $cl['sports'] === $clientClassified) {
            return [SportsSignalGroup::D, 'client_only_sports_projects'];
        }
        if ($clientClassified > 0 && $cl['non_sports'] === $clientClassified) {
            return [SportsSignalGroup::E, 'client_only_non_sports_projects'];
        }
        if ($cl !== null && $cl['total'] > 0) {
            return $clientClassified > 0
                ? [SportsSignalGroup::F, 'client_mixed_projects_no_link']
                : [SportsSignalGroup::F, 'client_only_unclassified_projects'];
        }

        return [SportsSignalGroup::G, 'no_erp_data'];
    }

    /** @return 'sports'|'non_sports'|'unclassified' */
    private function kindOf(mixed $type): string
    {
        if ($type === null || (int) $type === self::UNCLASSIFIED_PROJECT_TYPE) {
            return 'unclassified';
        }

        return in_array((int) $type, self::SPORTS_PROJECT_TYPES, true) ? 'sports' : 'non_sports';
    }

    /** @return array{total: int, sports: int, non_sports: int, unclassified: int} */
    private function emptyCounters(): array
    {
        return ['total' => 0, 'sports' => 0, 'non_sports' => 0, 'unclassified' => 0];
    }

    /**
     * @param  array<string, int>  $bySeq
     * @param  array<int, array<int, string>>  $streets  clientId => [complexId => ' normalised street ']
     * @param  array<int, list<Complex>>  $complexesByClient
     * @return array{0: ?string, 1: list<int>} link method (null = unlinked) and the complex ids
     */
    private function link(MirrorProject $project, int $clientId, array $bySeq, array $streets, array $complexesByClient): array
    {
        $seq = (int) $project->project_address_seq_nr;
        if ($seq > 0) {
            $complexId = $bySeq[(int) $project->relation_id.':'.$seq] ?? null;
            if ($complexId !== null) {
                return [Link::ADDRESS_SEQ, [$complexId]];
            }
        }

        $text = $this->normalize((string) $project->project_address_text);
        if ($text !== '' && isset($streets[$clientId])) {
            $haystack = ' '.$text.' ';
            $matches = [];
            foreach ($streets[$clientId] as $complexId => $needle) {
                if (str_contains($haystack, $needle)) {
                    $matches[] = $complexId;
                }
            }
            if ($matches !== []) {
                return [Link::ADDRESS_TEXT, $matches];
            }
        }

        $own = $complexesByClient[$clientId] ?? [];
        if (count($own) === 1) {
            return [Link::SINGLE_COMPLEX, [$own[0]->id]];
        }

        return [null, []];
    }

    private function strongest(string $current, string $candidate): string
    {
        $order = array_flip(Link::ALL);

        return $order[$candidate] < $order[$current] ? $candidate : $current;
    }

    /** Lower-case ASCII words separated by single spaces. */
    private function normalize(string $text): string
    {
        $ascii = Str::lower(Str::ascii($text));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }
}
