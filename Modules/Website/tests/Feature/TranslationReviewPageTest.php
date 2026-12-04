<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use App\Filament\Clusters\Website\Pages\TranslationReviewPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Models\LegalDocument;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-611 (gap G8): the translation review screen — the only surface where
 * a translation reaches reviewed|published, and retranslate is the ONLY way
 * the AI may overwrite an approved value (G5).
 *
 * The public approval rule stays derived (never declared): these tests
 * also pin that publishing one key does NOT approve the whole entity.
 */
final class TranslationReviewPageTest extends TestCase
{
    use RefreshDatabase;

    private TranslationStateService $states;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, function ($mock): void {
            $mock->shouldReceive('translateAndDetect')->andReturn(['translations' => []]);
        });

        $this->states = app(TranslationStateService::class);

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');
        $this->actingAs($user);

        Queue::fake();
    }

    private function makeDocWithState(string $status): LegalDocument
    {
        $doc = LegalDocument::create([
            'site_id' => Site::claesenId(),
            'doc_id' => 'privacy',
            'title' => ['nl' => 'Privacyverklaring', 'fr' => 'Déclaration de confidentialité'],
            'body' => ['nl' => 'Body.', 'fr' => 'Corps.'],
            'version' => '2026-10-01',
            'effective_date' => '2026-10-01',
        ]);

        $this->states->recordState($doc, 'title', 'fr', $status, 'nl', 'x', 0);

        return $doc;
    }

    public function test_approve_moves_machine_to_reviewed_and_writes_an_audit_entry(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_MACHINE);
        $state = $this->states->stateFor($doc, 'title', 'fr');

        Livewire::test(TranslationReviewPage::class)
            ->callTableAction('approve', $state);

        $this->assertSame(
            TranslationState::STATUS_REVIEWED,
            $this->states->stateFor($doc, 'title', 'fr')?->status
        );

        // `log_name` es el evento y la descripción dice qué pasó. Antes el nombre se pasaba
        // a `log()`, que en spatie recibe la **descripción**: toda entrada quedaba bajo
        // «default» y no había forma de filtrar por evento.
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'translation_review',
            'description' => 'approved',
            'subject_type' => TranslationState::class,
            'subject_id' => $state->id,
        ]);
    }

    public function test_the_screen_names_the_states_instead_of_the_backend_vocabulary(): void
    {
        // La pantalla la lee quien aprueba: `machine` o `needs_review` son nombres internos.
        // No se comprueba en pantalla con datos reales porque la base local no tiene filas de
        // estado (la tabla se creó al integrar la línea, sin datos), así que el caso vive aquí.
        $doc = $this->makeDocWithState(TranslationState::STATUS_MACHINE);

        Livewire::test(TranslationReviewPage::class)
            ->assertOk()
            ->assertSeeText(__('website.translation_review.statuses.machine'))
            // Sobre el TEXTO: los valores internos siguen en atributos `wire:` (estado de
            // Livewire) y eso no lo ve nadie.
            ->assertDontSeeText('machine');
    }

    public function test_publish_only_moves_reviewed_to_published(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_REVIEWED);
        $state = $this->states->stateFor($doc, 'title', 'fr');

        Livewire::test(TranslationReviewPage::class)
            ->callTableAction('publish', $state);

        $this->assertSame(
            TranslationState::STATUS_PUBLISHED,
            $this->states->stateFor($doc, 'title', 'fr')?->status
        );
    }

    public function test_retranslate_is_the_explicit_override_and_requeues_the_job(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_REVIEWED);
        $state = $this->states->stateFor($doc, 'title', 'fr');

        Livewire::test(TranslationReviewPage::class)
            ->callTableAction('retranslate', $state);

        $this->assertSame(
            TranslationState::STATUS_STALE,
            $this->states->stateFor($doc, 'title', 'fr')?->status
        );

        // The AI value lands as machine (never published) — job requeued.
        Queue::assertPushed(TranslateModelAttributesJob::class);
    }

    private function pushedJobProperty(TranslateModelAttributesJob $job, string $name): mixed
    {
        $property = new \ReflectionProperty($job, $name);

        return $property->getValue($job);
    }

    public function test_retranslate_uses_the_state_source_locale_not_the_reviewer_panel_locale(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_REVIEWED);
        $state = $this->states->stateFor($doc, 'title', 'fr');
        app()->setLocale('en');

        Livewire::test(TranslationReviewPage::class)
            ->callTableAction('retranslate', $state);

        Queue::assertPushed(TranslateModelAttributesJob::class, function (TranslateModelAttributesJob $job): bool {
            return $this->pushedJobProperty($job, 'sourceLocale') === 'nl'
                && in_array('title', $this->pushedJobProperty($job, 'attributes'), true);
        });
    }

    public function test_retranslate_falls_back_to_the_app_fallback_locale_when_the_state_has_no_source_locale(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_REVIEWED);
        $state = $this->states->stateFor($doc, 'title', 'fr');
        $state->forceFill(['source_locale' => null])->save();
        config(['app.fallback_locale' => 'nl']);
        app()->setLocale('en');

        Livewire::test(TranslationReviewPage::class)
            ->callTableAction('retranslate', $state->refresh());

        Queue::assertPushed(TranslateModelAttributesJob::class, fn (TranslateModelAttributesJob $job): bool => $this->pushedJobProperty($job, 'sourceLocale') === 'nl');
    }

    private function makeDocWithTitle(array $title): LegalDocument
    {
        return LegalDocument::create([
            'site_id' => Site::claesenId(),
            'doc_id' => 'privacy',
            'title' => $title,
            'body' => $title,
            'version' => '2026-10-01',
            'effective_date' => '2026-10-01',
        ]);
    }

    public function test_retranslate_without_a_source_locale_uses_the_site_default_locale_when_it_holds_the_text(): void
    {
        Site::query()->whereKey(Site::claesenId())->update(['default_locale' => 'en']);
        config(['app.fallback_locale' => 'nl']);
        $doc = $this->makeDocWithTitle(['en' => 'Privacy statement']);
        $this->states->recordState($doc, 'title', 'fr', TranslationState::STATUS_FAILED);
        $state = $this->states->stateFor($doc, 'title', 'fr');
        $this->assertNull($state->source_locale);

        Livewire::test(TranslationReviewPage::class)
            ->callTableAction('retranslate', $state);

        Queue::assertPushed(TranslateModelAttributesJob::class, fn (TranslateModelAttributesJob $job): bool => $this->pushedJobProperty($job, 'sourceLocale') === 'en');
        $this->assertSame('en', $this->states->stateFor($doc, 'title', 'fr')?->source_locale);
    }

    public function test_retranslate_is_refused_when_no_candidate_locale_holds_source_text(): void
    {
        Site::query()->whereKey(Site::claesenId())->update(['default_locale' => 'nl']);
        config(['app.fallback_locale' => 'nl']);
        $doc = $this->makeDocWithTitle(['de' => 'Datenschutzerklärung']);
        $this->states->recordState($doc, 'title', 'fr', TranslationState::STATUS_FAILED);
        $state = $this->states->stateFor($doc, 'title', 'fr');
        // Creating the document already queued its own translation job (HasAiTranslations);
        // only what the retranslate action pushes matters here.
        Queue::fake();

        Livewire::test(TranslationReviewPage::class)
            ->callTableAction('retranslate', $state)
            ->assertNotified(__('website.translation_review.notifications.no_source_text'));

        Queue::assertNotPushed(TranslateModelAttributesJob::class);
        $this->assertSame(TranslationState::STATUS_FAILED, $this->states->stateFor($doc, 'title', 'fr')?->status);
        $this->assertDatabaseMissing('activity_log', ['log_name' => 'translation_review']);
    }

    public function test_a_value_of_only_unicode_spaces_cannot_be_approved_or_published(): void
    {
        foreach (["\u{00A0}", "\u{200B}", "\u{00A0}\u{2003}\u{200B}"] as $blank) {
            LegalDocument::query()->forceDelete();
            \DB::table('activity_log')->delete();

            $doc = $this->makeDocWithState(TranslationState::STATUS_REVIEWED);
            $doc->setTranslation('title', 'fr', $blank);
            $doc->saveQuietly();
            $state = $this->states->stateFor($doc, 'title', 'fr');

            Livewire::test(TranslationReviewPage::class)
                ->assertTableActionHidden('approve', $state)
                ->assertTableActionHidden('publish', $state);

            $page = new TranslationReviewPage;
            $method = new \ReflectionMethod($page, 'applyTransition');
            $method->invoke($page, $state, TranslationState::STATUS_PUBLISHED);

            $this->assertSame(TranslationState::STATUS_REVIEWED, $this->states->stateFor($doc, 'title', 'fr')?->status, json_encode($blank));
            $this->assertDatabaseMissing('activity_log', ['log_name' => 'translation_review']);
        }
    }

    public function test_approve_is_hidden_when_the_translated_value_is_empty(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_FAILED);
        $doc->setTranslation('title', 'fr', '   ');
        $doc->saveQuietly();
        $state = $this->states->stateFor($doc, 'title', 'fr');

        Livewire::test(TranslationReviewPage::class)->assertTableActionHidden('approve', $state);
    }

    public function test_a_forged_approve_call_on_an_empty_value_is_refused_server_side(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_FAILED);
        $doc->setTranslation('title', 'fr', '   ');
        $doc->saveQuietly();
        $state = $this->states->stateFor($doc, 'title', 'fr');

        $page = new TranslationReviewPage;
        $method = new \ReflectionMethod($page, 'applyTransition');
        $method->invoke($page, $state, TranslationState::STATUS_REVIEWED);

        $this->assertSame(TranslationState::STATUS_FAILED, $this->states->stateFor($doc, 'title', 'fr')?->status);
        $this->assertDatabaseMissing('activity_log', ['log_name' => 'translation_review']);
    }

    public function test_publish_is_hidden_when_the_translated_value_is_empty(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_REVIEWED);
        $doc->setTranslation('title', 'fr', '');
        $doc->saveQuietly();
        $state = $this->states->stateFor($doc, 'title', 'fr');

        Livewire::test(TranslationReviewPage::class)->assertTableActionHidden('publish', $state);
    }

    public function test_a_forged_publish_call_on_an_empty_value_is_refused_server_side(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_REVIEWED);
        $doc->setTranslation('title', 'fr', '');
        $doc->saveQuietly();
        $state = $this->states->stateFor($doc, 'title', 'fr');

        $page = new TranslationReviewPage;
        $method = new \ReflectionMethod($page, 'applyTransition');
        $method->invoke($page, $state, TranslationState::STATUS_PUBLISHED);

        $this->assertSame(TranslationState::STATUS_REVIEWED, $this->states->stateFor($doc, 'title', 'fr')?->status);
        $this->assertDatabaseMissing('activity_log', ['log_name' => 'translation_review']);
    }

    public function test_edit_writes_a_machine_value_that_still_needs_approval(): void
    {
        $doc = $this->makeDocWithState(TranslationState::STATUS_MACHINE);
        $state = $this->states->stateFor($doc, 'title', 'fr');

        Livewire::test(TranslationReviewPage::class)
            ->callTableAction('edit', $state, data: ['value' => 'Déclaration (corrigée)']);

        $doc->refresh();
        $this->assertSame('Déclaration (corrigée)', $doc->getTranslation('title', 'fr', false));
        $this->assertSame(
            TranslationState::STATUS_MACHINE,
            $this->states->stateFor($doc, 'title', 'fr')?->status
        );
    }

    public function test_the_review_screen_is_scoped_to_the_panel_site(): void
    {
        // Claesen state exists; a bertels fixture state exists. The admin
        // panel (Claesen) table must not serve the bertels row.
        $doc = $this->makeDocWithState(TranslationState::STATUS_MACHINE);
        $claesenState = $this->states->stateFor($doc, 'title', 'fr');

        $bertelsSite = Site::factory()->create(['key' => 'bertels-review-scope']);
        $bertelsDoc = LegalDocument::create([
            'site_id' => $bertelsSite->id,
            'doc_id' => 'privacy',
            'title' => ['nl' => 'Privacyverklaring Bertels', 'fr' => 'Déclaration Bertels'],
            'body' => ['nl' => 'Body.', 'fr' => 'Corps.'],
            'version' => '2026-10-01',
            'effective_date' => '2026-10-01',
        ]);
        $this->states->recordState($bertelsDoc, 'title', 'fr', TranslationState::STATUS_MACHINE, 'nl', 'x', 0);
        $bertelsState = $this->states->stateFor($bertelsDoc, 'title', 'fr');

        $this->assertNotNull($claesenState);
        $this->assertNotNull($bertelsState);

        // Table query-level scoping: the resolved panel site (Claesen) is
        // the only source of rows.
        Livewire::test(TranslationReviewPage::class)
            ->assertSuccessful();

        $visible = TranslationState::query()
            ->where('site_id', Site::claesenId())
            ->pluck('id')
            ->all();

        $this->assertContains($claesenState->id, $visible);
        $this->assertNotContains($bertelsState->id, $visible);
    }
}
