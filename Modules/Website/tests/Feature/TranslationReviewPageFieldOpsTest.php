<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use App\Filament\Clusters\Website\Pages\TranslationReviewPage;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\TerrainType;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Models\LegalDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-780 S7 + S5: FieldOps translation states (site_id null) behind a super_admin-only
 * "FieldOps (catalogs)" filter, and the page's edit writing only its own locale key.
 */
final class TranslationReviewPageFieldOpsTest extends TestCase
{
    use RefreshDatabase;

    private TranslationStateService $states;

    protected function setUp(): void
    {
        parent::setUp();

        $this->states = app(TranslationStateService::class);
        Queue::fake();
    }

    private function actingAsRole(string $role): void
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);
    }

    /** @return array{0: TerrainType, 1: TranslationState} */
    private function fieldOpsRow(string $status = TranslationState::STATUS_MACHINE): array
    {
        $id = DB::table('fo_terrain_types')->insertGetId([
            'type' => json_encode(['nl' => 'Sportveld', 'en' => 'Sports field']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $type = TerrainType::find($id);
        $state = $this->states->recordState($type, 'type', 'en', $status, 'nl', 'x', 0);
        $this->assertNull($state->site_id);

        return [$type, $state];
    }

    private function claesenRow(): TranslationState
    {
        $doc = LegalDocument::create([
            'site_id' => Site::claesenId(),
            'doc_id' => 'privacy',
            'title' => ['nl' => 'Privacyverklaring', 'fr' => 'Déclaration'],
            'body' => ['nl' => 'Body.', 'fr' => 'Corps.'],
            'version' => '2026-10-01',
            'effective_date' => '2026-10-01',
        ]);

        return $this->states->recordState($doc, 'title', 'fr', TranslationState::STATUS_MACHINE, 'nl', 'x', 0);
    }

    public function test_super_admin_sees_fieldops_rows_only_with_the_filter_on(): void
    {
        $this->actingAsRole('super_admin');
        [, $fieldOps] = $this->fieldOpsRow();
        $claesen = $this->claesenRow();

        Livewire::test(TranslationReviewPage::class)
            ->assertCanSeeTableRecords([$claesen])
            ->assertCanNotSeeTableRecords([$fieldOps])
            ->filterTable('fieldops', true)
            ->assertCanSeeTableRecords([$fieldOps])
            ->assertCanNotSeeTableRecords([$claesen]);
    }

    public function test_a_non_super_admin_never_sees_fieldops_rows_nor_the_filter(): void
    {
        $this->actingAsRole('admin');
        [, $fieldOps] = $this->fieldOpsRow();
        $claesen = $this->claesenRow();

        Livewire::test(TranslationReviewPage::class)
            ->assertTableFilterHidden('fieldops')
            ->assertCanSeeTableRecords([$claesen])
            ->assertCanNotSeeTableRecords([$fieldOps])
            // A forged filter state must change nothing for this user.
            ->set('tableFilters.fieldops.isActive', true)
            ->assertCanNotSeeTableRecords([$fieldOps])
            ->assertCanSeeTableRecords([$claesen]);
    }

    public function test_actions_work_on_fieldops_rows(): void
    {
        $this->actingAsRole('super_admin');
        [$type, $state] = $this->fieldOpsRow();

        $page = Livewire::test(TranslationReviewPage::class)->filterTable('fieldops', true);

        $page->callTableAction('approve', $state);
        $this->assertSame(TranslationState::STATUS_REVIEWED, $this->states->stateFor($type, 'type', 'en')->status);

        $page->callTableAction('publish', $state);
        $this->assertSame(TranslationState::STATUS_PUBLISHED, $this->states->stateFor($type, 'type', 'en')->status);

        $page->callTableAction('retranslate', $state);
        $this->assertSame(TranslationState::STATUS_STALE, $this->states->stateFor($type, 'type', 'en')->status);
        Queue::assertPushed(TranslateModelAttributesJob::class);

        $page->callTableAction('edit', $state, data: ['value' => 'Sportsfield (edit)']);
        $this->assertSame(
            'Sportsfield (edit)',
            json_decode((string) DB::table('fo_terrain_types')->where('id', $type->id)->value('type'), true)['en']
        );
    }

    /** True while the page's applyEdit() is on the stack: the "right after the action's read" seam. */
    private static function insideApplyEdit(): bool
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            if (($frame['function'] ?? null) === 'applyEdit') {
                return true;
            }
        }

        return false;
    }

    public function test_edit_keeps_a_change_made_to_another_locale_right_after_the_action_read_the_model(): void
    {
        $this->actingAsRole('super_admin');
        $claesen = $this->claesenRow();
        $docId = $claesen->translatable_id;
        $page = Livewire::test(TranslationReviewPage::class);
        Queue::fake(); // creating the document queued its own job

        // One-shot: when applyEdit() reads the document, a human changes `nl` in the DB.
        $armed = true;
        LegalDocument::retrieved(function () use ($docId, &$armed): void {
            if (! $armed || ! self::insideApplyEdit()) {
                return;
            }
            $armed = false;
            $current = json_decode((string) DB::table('website_legal_documents')->where('id', $docId)->value('title'), true);
            DB::table('website_legal_documents')->where('id', $docId)->update([
                'title' => json_encode(['nl' => 'MARKER'] + $current),
            ]);
        });

        $page->callTableAction('edit', $claesen, data: ['value' => 'Déclaration (corrigée)']);

        $this->assertFalse($armed, 'the concurrent change was never injected');
        $title = json_decode((string) DB::table('website_legal_documents')->where('id', $docId)->value('title'), true);
        $this->assertSame('MARKER', $title['nl'], 'the concurrent edit of another locale was overwritten');
        $this->assertSame('Déclaration (corrigée)', $title['fr']);
        Queue::assertNothingPushed();
    }

    public function test_edit_on_a_row_deleted_after_the_read_writes_nothing_and_audits_nothing(): void
    {
        $this->actingAsRole('super_admin');
        [$type, $state] = $this->fieldOpsRow();
        $page = Livewire::test(TranslationReviewPage::class)->filterTable('fieldops', true);
        $before = DB::table('fo_terrain_types')->where('id', $type->id)->value('type');

        $armed = true;
        TerrainType::retrieved(function () use ($type, &$armed): void {
            if (! $armed || ! self::insideApplyEdit()) {
                return;
            }
            $armed = false;
            DB::table('fo_terrain_types')->where('id', $type->id)->update(['deleted_at' => now()]); // soft delete
        });

        $page->callTableAction('edit', $state, data: ['value' => 'Too late']);

        $this->assertFalse($armed, 'the delete was never injected');
        $this->assertSame($before, DB::table('fo_terrain_types')->where('id', $type->id)->value('type'));
        $this->assertSame(TranslationState::STATUS_MACHINE, TranslationState::query()->find($state->id)->status);
        $this->assertDatabaseCount('activity_log', 0);
        $page->assertNotified(__('website.translation_review.notifications.row_gone'));
    }

    public function test_edit_on_a_row_that_was_already_gone_is_refused_with_a_notification(): void
    {
        $this->actingAsRole('super_admin');
        [$type, $state] = $this->fieldOpsRow();
        $page = Livewire::test(TranslationReviewPage::class)->filterTable('fieldops', true);
        $before = DB::table('fo_terrain_types')->where('id', $type->id)->value('type');
        DB::table('fo_terrain_types')->where('id', $type->id)->update(['deleted_at' => now()]); // soft delete

        $page->callTableAction('edit', $state, data: ['value' => 'Too late']);

        $this->assertSame($before, DB::table('fo_terrain_types')->where('id', $type->id)->value('type'));
        $this->assertSame(TranslationState::STATUS_MACHINE, TranslationState::query()->find($state->id)->status);
        $this->assertDatabaseCount('activity_log', 0);
        $page->assertNotified(__('website.translation_review.notifications.row_gone'));
    }

    /** @return array<string, array{string}> */
    public static function tableActions(): array
    {
        return ['approve' => ['approve'], 'publish' => ['publish'], 'edit' => ['edit'], 'retranslate' => ['retranslate']];
    }

    #[DataProvider('tableActions')]
    public function test_a_forged_direct_mount_of_an_action_on_a_fieldops_state_by_a_non_super_admin_is_refused(string $action): void
    {
        $this->actingAsRole('admin');
        // Each action on a row it can really mount, so only the role guard can refuse it
        // (publish is only offered on a reviewed row).
        $status = $action === 'publish' ? TranslationState::STATUS_REVIEWED : TranslationState::STATUS_MACHINE;
        [$type, $state] = $this->fieldOpsRow($status);
        $before = DB::table('fo_terrain_types')->where('id', $type->id)->value('type');

        // No Filament testing preflight (callTableAction checks the table first): raw Livewire
        // calls with the forged FieldOps filter state, exactly what a hand-made request sends.
        $page = Livewire::test(TranslationReviewPage::class)->set('tableFilters.fieldops.isActive', true);

        // Filament swallows the unresolvable record inside mountAction() and unmounts: the
        // observable result is that NO action stays mounted (no exception reaches the caller).
        $page->call('mountTableAction', $action, (string) $state->id);
        $this->assertSame([], $page->get('mountedActions'), 'the forged FieldOps action was mounted');

        // Nothing is mounted, so calling it executes nothing.
        $page->call('callMountedTableAction');
        $this->assertSame([], $page->get('mountedActions'));

        $this->assertSame($status, TranslationState::query()->find($state->id)->status);
        $this->assertSame($before, DB::table('fo_terrain_types')->where('id', $type->id)->value('type'));
        $this->assertDatabaseCount('activity_log', 0);
        Queue::assertNothingPushed();
    }
}
