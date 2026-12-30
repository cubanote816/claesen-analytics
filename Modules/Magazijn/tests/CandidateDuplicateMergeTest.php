<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Actions\MarkCandidateDuplicateAction;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ViewCandidate;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Magazijn\Exceptions\CandidateNotPendingException;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Services\CandidateResolver;
use Tests\TestCase;

/** MAG-32 S6/S7: "Dubbel van kandidaat…" — a candidate that repeats another one is closed as a duplicate of it. */
class CandidateDuplicateMergeTest extends TestCase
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

    private function candidate(array $attributes = [], ?string $quantity = null): Candidate
    {
        $candidate = Candidate::create($attributes + ['description' => 'Spot buiten 20W zwart', 'status' => 'pending', 'reported_by' => $this->reporter->id, 'source' => 'app']);
        if ($quantity !== null) {
            $this->addCount($candidate, $quantity);
        }

        return $candidate;
    }

    private function addCount(Candidate $candidate, string $quantity, bool $voided = false): CandidateCount
    {
        $count = CandidateCount::create(['candidate_id' => $candidate->id, 'user_id' => $this->reporter->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => $quantity]);
        if ($voided) {
            $count->forceFill(['voided_at' => now(), 'voided_by' => $this->office->id, 'void_reason' => 'Dubbel'])->save();
        }

        return $count;
    }

    private function mark(Candidate $duplicate, ?int $originalId)
    {
        return Livewire::test(ListCandidates::class)->callAction(TestAction::make('mark_duplicate')->table($duplicate), ['original_id' => $originalId]);
    }

    // S6 — the model
    public function test_duplicate_is_a_status_with_a_label_in_both_languages(): void
    {
        $this->assertContains('duplicate', Candidate::STATUSES);
        $this->assertSame('duplicate', Candidate::DUPLICATE);
        $this->assertSame('Duplicate', __('magazijn.candidates.statuses.duplicate'));
        $this->assertSame('Duplicate of candidate…', __('magazijn.candidates.actions.mark_duplicate'));
        app()->setLocale('nl');
        $this->assertSame('Dubbel', __('magazijn.candidates.statuses.duplicate'));
        $this->assertSame('Dubbel van kandidaat…', __('magazijn.candidates.actions.mark_duplicate'));
    }

    // S6 — visibility
    public function test_the_action_is_on_the_row_and_the_view_page_of_a_pending_candidate_only(): void
    {
        $pending = $this->candidate();
        $done = $this->candidate(['status' => 'rejected', 'reason' => 'x']);

        Livewire::test(ListCandidates::class)->assertActionVisible(TestAction::make('mark_duplicate')->table($pending));
        Livewire::test(ListCandidates::class)->set('activeTab', 'rejected')->assertActionHidden(TestAction::make('mark_duplicate')->table($done));
        Livewire::test(ViewCandidate::class, ['record' => $pending->id])->assertActionVisible('mark_duplicate');
        Livewire::test(ViewCandidate::class, ['record' => $done->id])->assertActionHidden('mark_duplicate');
    }

    public function test_the_action_is_hidden_when_access_is_lost(): void
    {
        $candidate = $this->candidate();
        $page = Livewire::test(ListCandidates::class)->assertActionVisible(TestAction::make('mark_duplicate')->table($candidate));
        $this->office->is_active = false;

        $page->assertActionHidden(TestAction::make('mark_duplicate')->table($candidate));
    }

    // S6 — the merge
    public function test_it_sets_status_link_and_resolver_and_moves_the_count_to_an_uncounted_original(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 29)->setTime(11, 0));
        $original = $this->candidate(['description' => 'Spot origineel']);
        $duplicate = $this->candidate(['description' => 'Spot dubbel'], '3');
        $this->addCount($duplicate, '5');

        $this->mark($duplicate, $original->id)->assertHasNoActionErrors()
            ->assertNotified(Notification::make()->title(__('magazijn.candidates.notifications.duplicate_title'))->body(__('magazijn.candidates.notifications.duplicate_count_moved'))->success());

        $duplicate->refresh();
        $this->assertSame('duplicate', $duplicate->status);
        $this->assertSame($original->id, $duplicate->duplicate_of_id);
        $this->assertSame($this->office->id, $duplicate->resolved_by);
        $this->assertTrue($duplicate->resolved_at->equalTo(now()));
        $this->assertSame('pending', $original->fresh()->status);

        $moved = $original->counts()->sole();
        $this->assertSame('5.000', $moved->quantity);
        $this->assertSame($this->office->id, $moved->user_id);
        $this->assertSame('MAG-32: from duplicate #'.$duplicate->id, $moved->note);
        $this->assertSame(2, $duplicate->counts()->count(), 'the duplicate keeps its own counts');
        $this->assertSame(0, StockCount::count());
        $this->assertSame($moved->id, $original->fresh()->latestCount->id);
        $this->assertNotContains($moved->client_uuid, $duplicate->counts()->pluck('client_uuid')->all());
    }

    public function test_the_latest_non_voided_count_of_the_duplicate_moves(): void
    {
        $original = $this->candidate();
        $duplicate = $this->candidate([], '4');
        $this->addCount($duplicate, '40', voided: true);

        $this->mark($duplicate, $original->id)->assertHasNoActionErrors();

        $this->assertSame('4.000', $original->counts()->sole()->quantity);
    }

    public function test_an_original_that_was_voided_everywhere_counts_as_uncounted(): void
    {
        $original = $this->candidate();
        $this->addCount($original, '9', voided: true);
        $duplicate = $this->candidate([], '4');

        $this->mark($duplicate, $original->id)->assertHasNoActionErrors();

        $this->assertSame(2, $original->counts()->count());
        $this->assertSame('4.000', $original->fresh()->latestCount->quantity);
    }

    public function test_nothing_moves_when_the_original_already_has_a_count(): void
    {
        $original = $this->candidate([], '7');
        $duplicate = $this->candidate([], '3');

        $this->mark($duplicate, $original->id)->assertHasNoActionErrors()
            ->assertNotified(Notification::make()->title(__('magazijn.candidates.notifications.duplicate_title'))->body(__('magazijn.candidates.notifications.original_already_counted'))->warning());

        $this->assertSame('duplicate', $duplicate->fresh()->status);
        $this->assertSame(['7.000'], $original->counts()->pluck('quantity')->all());
        $this->assertSame(1, $duplicate->counts()->count());
    }

    public function test_nothing_moves_when_the_original_is_already_created_in_cafca(): void
    {
        $original = $this->candidate(['status' => 'created_in_cafca']);
        $duplicate = $this->candidate([], '3');

        $this->mark($duplicate, $original->id)->assertHasNoActionErrors();

        $this->assertSame('duplicate', $duplicate->fresh()->status);
        $this->assertSame($original->id, $duplicate->fresh()->duplicate_of_id);
        $this->assertSame(0, $original->counts()->count());
    }

    public function test_a_duplicate_without_a_count_moves_nothing(): void
    {
        $original = $this->candidate();
        $duplicate = $this->candidate();

        $this->mark($duplicate, $original->id)->assertHasNoActionErrors()
            ->assertNotified(Notification::make()->title(__('magazijn.candidates.notifications.duplicate_title'))->body(__('magazijn.candidates.notifications.duplicate_no_count'))->success());

        $this->assertSame('duplicate', $duplicate->fresh()->status);
        $this->assertSame(0, CandidateCount::count());
    }

    public function test_a_duplicate_whose_counts_are_all_voided_moves_nothing(): void
    {
        $original = $this->candidate();
        $duplicate = $this->candidate();
        $this->addCount($duplicate, '3', voided: true);

        $this->mark($duplicate, $original->id)->assertHasNoActionErrors();

        $this->assertSame(0, $original->counts()->count());
    }

    public function test_the_merge_works_from_the_view_page_too(): void
    {
        $original = $this->candidate();
        $duplicate = $this->candidate([], '2');

        Livewire::test(ViewCandidate::class, ['record' => $duplicate->id])
            ->callAction('mark_duplicate', ['original_id' => $original->id])->assertHasNoActionErrors();

        $this->assertSame('duplicate', $duplicate->fresh()->status);
        $this->assertSame('2.000', $original->fresh()->latestCount->quantity);
    }

    // S6 — refusals
    public function test_a_candidate_cannot_be_its_own_original_and_the_original_must_be_open(): void
    {
        $duplicate = $this->candidate([], '3');
        $bad = [
            'itself' => $duplicate->id,
            'rejected' => $this->candidate(['status' => 'rejected', 'reason' => 'x'])->id,
            'existing' => $this->candidate(['status' => 'existing'])->id,
            'duplicate' => $this->candidate(['status' => 'duplicate'])->id,
            'unknown' => 999999,
            'nothing' => null,
        ];

        foreach ($bad as $id) {
            $this->mark($duplicate, $id)->assertHasActionErrors(['original_id']);
        }

        $this->assertSame('pending', $duplicate->fresh()->status);
        $this->assertNull($duplicate->fresh()->duplicate_of_id);
        $this->assertSame(1, CandidateCount::count());
    }

    public function test_the_originals_to_pick_are_the_other_open_candidates_found_by_description_barcode_or_reference(): void
    {
        $self = $this->candidate(['description' => 'Spot zelf', 'barcode' => '5400000000099']);
        $pending = $this->candidate(['description' => 'Spot pending', 'barcode' => '5400000000099']);
        $created = $this->candidate(['description' => 'Kabel', 'supplier_reference' => 'KB-16', 'status' => 'created_in_cafca']);
        foreach (['existing', 'rejected', 'duplicate'] as $status) {
            $this->candidate(['description' => 'Spot '.$status, 'barcode' => '5400000000099', 'supplier_reference' => 'KB-16', 'status' => $status]);
        }

        $this->assertSame([$pending->id], array_keys(MarkCandidateDuplicateAction::search('5400000000099', $self->id)));
        $this->assertSame([$pending->id], array_keys(MarkCandidateDuplicateAction::search('spot', $self->id)));
        $this->assertSame([$created->id], array_keys(MarkCandidateDuplicateAction::search('KB-16', $self->id)));
        $this->assertStringContainsString('#'.$pending->id.' Spot pending', MarkCandidateDuplicateAction::search('pending', $self->id)[$pending->id]);
        $this->assertSame([], MarkCandidateDuplicateAction::search('zelf', $self->id));
    }

    public function test_a_candidate_created_in_cafca_is_a_valid_original(): void
    {
        $original = $this->candidate(['status' => 'created_in_cafca']);
        $duplicate = $this->candidate();

        $this->mark($duplicate, $original->id)->assertHasNoActionErrors();
        $this->assertSame($original->id, $duplicate->fresh()->duplicate_of_id);
    }

    public function test_the_service_refuses_a_duplicate_that_is_not_pending_and_itself(): void
    {
        $original = $this->candidate();
        $closed = $this->candidate(['status' => 'rejected', 'reason' => 'x'], '3');
        $pending = $this->candidate([], '3');

        try {
            app(CandidateResolver::class)->markDuplicate($closed, $original, $this->office);
            $this->fail('A closed candidate cannot become a duplicate.');
        } catch (CandidateNotPendingException) {
            $this->assertSame('rejected', $closed->fresh()->status);
            $this->assertNull($closed->fresh()->duplicate_of_id);
            $this->assertSame(0, $original->counts()->count());
        }

        try {
            app(CandidateResolver::class)->markDuplicate($pending, $pending, $this->office);
            $this->fail('A candidate cannot be its own original.');
        } catch (\InvalidArgumentException) {
            $this->assertSame('pending', $pending->fresh()->status);
            $this->assertNull($pending->fresh()->duplicate_of_id);
        }
    }

    public function test_deleting_the_original_clears_the_link(): void
    {
        $original = $this->candidate();
        $duplicate = $this->candidate();
        $this->mark($duplicate, $original->id)->assertHasNoActionErrors();

        $original->delete();

        $this->assertNull($duplicate->fresh()->duplicate_of_id);
        $this->assertSame('duplicate', $duplicate->fresh()->status);
    }

    // S6 — where the duplicate shows up
    public function test_the_panel_has_a_duplicate_tab_and_the_view_links_to_the_original(): void
    {
        $original = $this->candidate(['description' => 'Spot origineel']);
        $duplicate = $this->candidate(['description' => 'Spot dubbel']);
        $this->mark($duplicate, $original->id)->assertHasNoActionErrors();

        Livewire::test(ListCandidates::class)
            ->set('activeTab', 'duplicate')->assertCanSeeTableRecords([$duplicate])->assertCanNotSeeTableRecords([$original])
            ->assertTableColumnStateSet('status', 'duplicate', $duplicate);

        $page = Livewire::test(ViewCandidate::class, ['record' => $duplicate->id])
            ->assertSee('Spot origineel')
            ->assertActionHidden('mark_duplicate');
        $this->assertStringContainsString('/magazijn-nieuwe-producten/'.$original->id, $page->html());

    }

    public function test_the_api_accepts_the_duplicate_status_filter(): void
    {
        $original = $this->candidate(['description' => 'Spot origineel']);
        $duplicate = $this->candidate(['description' => 'Spot dubbel']);
        $this->mark($duplicate, $original->id)->assertHasNoActionErrors();

        $this->actingAs($this->reporter)->getJson('/api/v1/magazijn/candidates?status=duplicate')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $duplicate->id)->assertJsonPath('data.0.status', 'duplicate');
        $this->actingAs($this->reporter)->getJson('/api/v1/magazijn/candidates?status=pending')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $original->id);
        $this->actingAs($this->reporter)->getJson('/api/v1/magazijn/candidates?status=nope')->assertUnprocessable();
    }

    public function test_a_duplicate_can_no_longer_be_counted_through_the_api(): void
    {
        $original = $this->candidate();
        $duplicate = $this->candidate([], '3');
        $this->mark($duplicate, $original->id)->assertHasNoActionErrors();

        $this->actingAs($this->reporter)->postJson("/api/v1/magazijn/candidates/{$duplicate->id}/counts", ['quantity' => 1, 'client_uuid' => (string) Str::uuid()])
            ->assertStatus(409);
    }
}
