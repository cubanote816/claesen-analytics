<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ViewCandidate;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\RelationManagers\CandidateCountsRelationManager;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Magazijn\Exceptions\CandidateNotPendingException;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\CandidateExport;
use Modules\Magazijn\Services\CandidateResolver;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** MAG-32 S5/S7: "Telling ongeldig maken" — a repeated candidate count is voided with a reason, never deleted. */
class CandidateVoidCountTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private User $office;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->reporter = $this->officeUser(['name' => 'Jan Peeters']);
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
    }

    private function candidate(array $attributes = []): Candidate
    {
        return Candidate::create($attributes + ['description' => 'Spot buiten 20W zwart', 'status' => 'pending', 'reported_by' => $this->reporter->id, 'source' => 'app']);
    }

    private function addCount(Candidate $candidate, string $quantity): CandidateCount
    {
        return CandidateCount::create(['candidate_id' => $candidate->id, 'user_id' => $this->reporter->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => $quantity]);
    }

    private function voided(CandidateCount $count): CandidateCount
    {
        $count->forceFill(['voided_at' => now(), 'voided_by' => $this->office->id, 'void_reason' => 'Dubbel'])->save();

        return $count;
    }

    private function manager(Candidate $candidate)
    {
        return Livewire::test(CandidateCountsRelationManager::class, ['ownerRecord' => $candidate, 'pageClass' => ViewCandidate::class]);
    }

    private function void(CandidateCount $count, array $data)
    {
        return $this->manager($count->candidate)->callAction(TestAction::make('void_count')->table($count), $data);
    }

    // S5 — visibility
    public function test_the_action_is_visible_for_an_open_count_of_a_pending_candidate_only(): void
    {
        $pending = $this->candidate();
        $open = $this->addCount($pending, '3');
        $voided = $this->voided($this->addCount($pending, '4'));
        $done = $this->candidate(['status' => 'created_in_cafca']);
        $doneCount = $this->addCount($done, '5');

        $this->manager($pending)
            ->assertActionVisible(TestAction::make('void_count')->table($open))
            ->assertActionHidden(TestAction::make('void_count')->table($voided));
        $this->manager($done)->assertActionHidden(TestAction::make('void_count')->table($doneCount));
    }

    public function test_the_action_is_labelled_in_the_user_language(): void
    {
        $this->assertSame('Void count', __('magazijn.candidates.actions.void_count'));
        app()->setLocale('nl');
        $this->assertSame('Telling ongeldig maken', __('magazijn.candidates.actions.void_count'));
        $this->assertSame('Ongeldig', __('magazijn.candidates.counts.voided'));
    }

    // S5 — the form
    public function test_the_reason_is_required_and_at_most_500_characters(): void
    {
        $candidate = $this->candidate();
        $count = $this->addCount($candidate, '3');

        foreach (['', '   ', str_repeat('x', 501)] as $reason) {
            $this->void($count, ['reason' => $reason])->assertHasActionErrors(['reason']);
        }

        $this->assertNull($count->fresh()->voided_at);
        $this->assertSame(1, CandidateCount::count());
    }

    public function test_voiding_sets_who_when_and_why_and_deletes_nothing(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 29)->setTime(10, 15));
        $candidate = $this->candidate();
        $kept = $this->addCount($candidate, '3');
        $count = $this->addCount($candidate, '3');

        $this->void($count, ['reason' => '  Per ongeluk dubbel opgeslagen  '])->assertHasNoActionErrors()->assertNotified();

        $count->refresh();
        $this->assertSame('Per ongeluk dubbel opgeslagen', $count->void_reason);
        $this->assertSame($this->office->id, $count->voided_by);
        $this->assertTrue($count->voided_at->equalTo(now()));
        $this->assertSame(2, CandidateCount::count(), 'nothing is deleted');
        $this->assertNull($kept->fresh()->voided_at);
        $this->assertSame('3.000', $count->quantity);
        $this->assertSame('pending', $candidate->fresh()->status);
    }

    public function test_the_reason_of_exactly_500_characters_is_accepted(): void
    {
        $count = $this->addCount($this->candidate(), '3');

        $this->void($count, ['reason' => str_repeat('é', 500)])->assertHasNoActionErrors();
        $this->assertSame(500, mb_strlen($count->fresh()->void_reason));
    }

    // S5 — the history list
    public function test_a_voided_count_stays_in_the_history_with_a_badge_who_when_and_why(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 29)->setTime(10, 15));
        $candidate = $this->candidate();
        $open = $this->addCount($candidate, '3');
        $voided = $this->voided($this->addCount($candidate, '4'));

        $this->manager($candidate)
            ->assertCountTableRecords(2)
            ->assertCanSeeTableRecords([$open, $voided])
            ->assertTableColumnStateSet('voided', 'Voided', $voided)
            ->assertTableColumnStateSet('voided', null, $open)
            ->assertTableColumnHasDescription('voided', 'Lien Smet · 29/12/2026 10:15 · Dubbel', $voided)
            ->assertSee('line-through');
    }

    // S5 — "latest count" skips voided counts
    public function test_the_api_latest_count_falls_back_to_the_previous_non_voided_count_or_null(): void
    {
        $candidate = $this->candidate();
        $first = $this->addCount($candidate, '3');
        $second = $this->addCount($candidate, '3');
        $reader = $this->actingAs($this->reporter);

        $reader->getJson('/api/v1/magazijn/candidates')->assertOk()->assertJsonPath('data.0.latest_count.quantity', 3);
        $this->voided($second);
        $reader->getJson('/api/v1/magazijn/candidates')->assertOk()->assertJsonPath('data.0.latest_count.quantity', 3)
            ->assertJsonPath('data.0.latest_count.counted_at', $first->fresh()->created_at->toIso8601String());

        $this->voided($first);
        $reader->getJson('/api/v1/magazijn/candidates')->assertOk()->assertJsonPath('data.0.latest_count', null);
    }

    public function test_the_api_skips_a_voided_latest_count_in_favour_of_an_earlier_different_one(): void
    {
        $candidate = $this->candidate();
        $this->addCount($candidate, '2');
        $this->voided($this->addCount($candidate, '9'));

        $this->actingAs($this->reporter)->getJson('/api/v1/magazijn/candidates')->assertJsonPath('data.0.latest_count.quantity', 2);
    }

    public function test_the_panel_column_and_sort_use_the_latest_non_voided_count(): void
    {
        $a = $this->candidate(['description' => 'A']);
        $this->addCount($a, '1');
        $this->voided($this->addCount($a, '50'));
        $b = $this->candidate(['description' => 'B']);
        $this->addCount($b, '3');
        $none = $this->candidate(['description' => 'C']);
        $this->voided($this->addCount($none, '7'));

        Livewire::test(ListCandidates::class)
            ->assertTableColumnStateSet('latestCount.quantity', '1.000', $a)
            ->assertTableColumnStateSet('latestCount.quantity', null, $none)
            ->sortTable('latestCount.quantity')
            ->assertCanSeeTableRecords([$a, $b, $none], inOrder: true)
            ->sortTable('latestCount.quantity', 'desc')
            ->assertCanSeeTableRecords([$b, $a, $none], inOrder: true);
    }

    public function test_the_export_uses_the_non_voided_count(): void
    {
        $candidate = $this->candidate();
        $this->addCount($candidate, '4');
        $this->voided($this->addCount($candidate, '40'));
        $allVoided = $this->candidate(['description' => 'Leeg']);
        $this->voided($this->addCount($allVoided, '8'));

        $path = sys_get_temp_dir().'/magazijn-void-'.bin2hex(random_bytes(6)).'.xlsx';
        app(CandidateExport::class)->write($path, [$candidate->id, $allVoided->id]);
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($path);

        $byName = [];
        foreach (array_slice($rows, 4) as $row) {
            $byName[$row[1]] = $row[7] ?? null;
        }
        $this->assertEquals(4, $byName['Spot buiten 20W zwart']);
        $this->assertContains($byName['Leeg'], [null, '']);
    }

    public function test_is_existing_article_moves_the_latest_non_voided_count(): void
    {
        $candidate = $this->candidate();
        $kept = $this->addCount($candidate, '6');
        $voided = $this->voided($this->addCount($candidate, '60'));
        $product = $this->product('ARM-LED-400');

        $this->assertSame(CandidateResolver::MOVED, app(CandidateResolver::class)->markExisting($candidate, $product, $this->office));

        $this->assertSame('6.000', StockLevel::firstWhere('product_id', $product->id)->quantity);
        $this->assertNotNull($kept->fresh()->moved_stock_count_id);
        $this->assertNull($voided->fresh()->moved_stock_count_id);
    }

    public function test_is_existing_article_with_only_voided_counts_moves_nothing(): void
    {
        $candidate = $this->candidate();
        $this->voided($this->addCount($candidate, '60'));

        $this->assertSame(CandidateResolver::NO_COUNT, app(CandidateResolver::class)->markExisting($candidate, $this->product('ARM-LED-400'), $this->office));
        $this->assertSame(0, StockCount::count());
        $this->assertSame('existing', $candidate->fresh()->status);
    }

    // S5 — refusals (the service is the guard behind the hidden action)
    public function test_voiding_a_voided_count_is_refused_and_changes_nothing(): void
    {
        $count = $this->voided($this->addCount($this->candidate(), '3'));
        $before = $count->fresh()->only(['voided_at', 'voided_by', 'void_reason']);

        try {
            app(CandidateResolver::class)->voidCount($count, $this->reporter, 'Nog eens');
            $this->fail('A voided count cannot be voided again.');
        } catch (\InvalidArgumentException) {
            $this->assertEquals($before, $count->fresh()->only(['voided_at', 'voided_by', 'void_reason']));
        }
    }

    public function test_voiding_a_count_of_a_candidate_that_is_not_pending_is_refused(): void
    {
        $candidate = $this->candidate(['status' => 'rejected', 'reason' => 'x']);
        $count = $this->addCount($candidate, '3');

        $this->expectException(CandidateNotPendingException::class);
        try {
            app(CandidateResolver::class)->voidCount($count, $this->office, 'Dubbel');
        } finally {
            $this->assertNull($count->fresh()->voided_at);
        }
    }

    public function test_the_action_needs_access_again_when_called(): void
    {
        $count = $this->addCount($this->candidate(), '3');
        $page = $this->manager($count->candidate)->assertActionVisible(TestAction::make('void_count')->table($count));
        $this->office->is_active = false;

        $page->assertActionHidden(TestAction::make('void_count')->table($count));
        $this->assertNull($count->fresh()->voided_at);
    }
}
