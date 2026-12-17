<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\Pages\AddressSettingsPage;
use App\Filament\Clusters\Website\Pages\OpeningHoursSettingsPage;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Website\Models\SiteSetting;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-823 T1 (S2 S3 S4): `hours` and `address_country` are ONE input with no locale prefix, on
 * both panels, each with its own site's data.
 */
final class WebsiteSettingsSingleInputTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Queue::fake();
    }

    /** @return array<string, array{0: string, 1: int}> panel => [panel id, site id] */
    private function panels(): array
    {
        $organization = Organization::factory()->create(['slug' => 'electro-bertels']);
        $bertels = Site::factory()->create(['organization_id' => $organization->id, 'key' => 'electro-bertels', 'status' => Site::STATUS_ACTIVE]);

        return [
            'claesen' => ['admin', Site::claesenId()],
            'bertels' => ['bertels', $bertels->id],
        ];
    }

    private function onPanel(string $panel): void
    {
        Filament::setCurrentPanel(Filament::getPanel($panel));
    }

    private function row(int $siteId, string $key): ?SiteSetting
    {
        return SiteSetting::query()->where('site_id', $siteId)->where('key', $key)->first();
    }

    public function test_each_translatable_key_is_one_input_without_locale_boxes_on_both_panels(): void
    {
        foreach ($this->panels() as [$panel, $siteId]) {
            $this->onPanel($panel);

            Livewire::test(OpeningHoursSettingsPage::class)
                ->assertFormFieldExists('hours')
                ->assertFormFieldDoesNotExist('hours.nl')
                ->assertFormFieldDoesNotExist('hours.en')
                ->assertFormFieldDoesNotExist('hours.fr')
                ->assertFormFieldDoesNotExist('hours.de');

            Livewire::test(AddressSettingsPage::class)
                ->assertFormFieldExists('address_country')
                ->assertFormFieldDoesNotExist('address_country.nl');
        }
    }

    public function test_the_input_loads_the_source_text_of_each_panels_own_site(): void
    {
        $panels = $this->panels();
        SiteSetting::query()->create(['site_id' => $panels['claesen'][1], 'key' => 'hours', 'type' => 'translatable', 'value' => ['nl' => 'ma–vr · 8:00–17:00', 'en' => 'Mon–Fri 8–5']]);
        SiteSetting::query()->create(['site_id' => $panels['bertels'][1], 'key' => 'hours', 'type' => 'translatable', 'value' => ['fr' => 'Mardi à vendredi', 'en' => 'Tue–Fri']]);

        $this->onPanel('admin');
        Livewire::test(OpeningHoursSettingsPage::class)->assertFormSet(['hours' => 'ma–vr · 8:00–17:00']);

        // No nl value: the first filled one.
        $this->onPanel('bertels');
        Livewire::test(OpeningHoursSettingsPage::class)->assertFormSet(['hours' => 'Mardi à vendredi']);
    }

    public function test_the_source_is_the_locale_the_last_save_was_detected_in_not_nl(): void
    {
        $siteId = $this->panels()['claesen'][1];
        $text = 'Open from Monday until Friday';
        $setting = SiteSetting::query()->create(['site_id' => $siteId, 'key' => 'hours', 'type' => 'translatable', 'value' => ['en' => $text, 'nl' => 'x', 'fr' => 'y']]);
        // The engine relocated the English text to `en`; nl/fr are translations awaiting review.
        app(\Modules\Intelligence\Services\TranslationStateService::class)->recordState($setting, 'value', 'nl', 'machine', 'en');
        app(\Modules\Intelligence\Services\TranslationStateService::class)->recordState($setting, 'value', 'fr', 'machine', 'en');

        $this->onPanel('admin');
        Livewire::test(OpeningHoursSettingsPage::class)->assertFormSet(['hours' => $text]);
    }

    public function test_saving_writes_the_typed_text_and_queues_detection_and_translation_on_both_panels(): void
    {
        foreach ($this->panels() as $name => [$panel, $siteId]) {
            $this->onPanel($panel);
            Queue::fake();

            Livewire::test(OpeningHoursSettingsPage::class)
                ->fillForm(['hours' => "Ouvert du lundi au vendredi ({$name})"])
                ->call('save')
                ->assertHasNoFormErrors();

            $row = $this->row($siteId, 'hours');
            $this->assertNotNull($row);
            $this->assertSame('translatable', $row->type);
            $this->assertSame("Ouvert du lundi au vendredi ({$name})", $row->sourceText());
            $this->assertCount(1, array_filter($row->value));

            Queue::assertPushed(
                TranslateModelAttributesJob::class,
                fn (TranslateModelAttributesJob $job): bool => (fn () => $this->modelId === $row->id
                    && $this->attributes === ['value']
                    && $this->relocateSource === true)->call($job),
            );
        }

        // Each site kept its own row.
        $this->assertSame(2, SiteSetting::query()->where('key', 'hours')->count());
    }

    public function test_resaving_an_unchanged_text_keeps_translations_and_approvals(): void
    {
        $siteId = $this->panels()['claesen'][1];
        $setting = SiteSetting::query()->create(['site_id' => $siteId, 'key' => 'address_country', 'type' => 'translatable', 'value' => ['nl' => 'België', 'fr' => 'Belgique']]);
        app(\Modules\Intelligence\Services\TranslationStateService::class)->recordState($setting, 'value', 'fr', 'reviewed', 'nl');
        Queue::fake();

        $this->onPanel('admin');
        Livewire::test(AddressSettingsPage::class)
            ->assertFormSet(['address_country' => 'België'])
            ->call('save');

        $this->assertEquals(['nl' => 'België', 'fr' => 'Belgique'], $setting->fresh()->value);
        $this->assertSame('reviewed', TranslationState::query()->where('translatable_id', $setting->id)->value('status'));
        Queue::assertNotPushed(TranslateModelAttributesJob::class);
    }

    public function test_a_new_text_discards_the_old_translations_and_clearing_it_stores_an_empty_value(): void
    {
        $siteId = $this->panels()['claesen'][1];
        $setting = SiteSetting::query()->create(['site_id' => $siteId, 'key' => 'hours', 'type' => 'translatable', 'value' => ['nl' => 'oud', 'en' => 'old']]);
        app(\Modules\Intelligence\Services\TranslationStateService::class)->recordState($setting, 'value', 'en', 'reviewed', 'nl');

        $this->onPanel('admin');
        Livewire::test(OpeningHoursSettingsPage::class)->fillForm(['hours' => 'nieuw'])->call('save');
        $this->assertSame(['nl' => 'nieuw'], $setting->fresh()->value);
        $this->assertSame(0, TranslationState::query()->where('translatable_id', $setting->id)->count());

        Livewire::test(OpeningHoursSettingsPage::class)->fillForm(['hours' => ''])->call('save');
        $this->assertSame([], $setting->fresh()->value);
    }

    public function test_the_unsaved_bar_and_discard_follow_the_single_input(): void
    {
        $siteId = $this->panels()['bertels'][1];
        SiteSetting::query()->create(['site_id' => $siteId, 'key' => 'address_country', 'type' => 'translatable', 'value' => ['nl' => 'België']]);

        $this->onPanel('bertels');
        $page = Livewire::test(AddressSettingsPage::class);
        $this->assertFalse($page->instance()->hasUnsavedChanges());

        $page->fillForm(['address_country' => 'Belgique']);
        $this->assertTrue($page->instance()->hasUnsavedChanges());

        $page->fillForm(['address_country' => 'België']);
        $this->assertFalse($page->instance()->hasUnsavedChanges());

        $page->fillForm(['address_country' => 'Belgique'])->call('discard')->assertFormSet(['address_country' => 'België']);
        $this->assertSame(['nl' => 'België'], $this->row($siteId, 'address_country')->value);
    }

    public function test_the_form_tells_the_editor_where_the_translations_are_approved(): void
    {
        $this->onPanel('admin');

        Livewire::test(OpeningHoursSettingsPage::class)->assertSee(__('website.site_settings.translatable_hint'));
        $this->assertStringContainsString('Translation review', __('website.site_settings.translatable_hint'));
    }

    /** CLA-850: clearing a translatable setting queues no translation job (nothing to translate). */
    public function test_clearing_a_translatable_setting_queues_no_translation(): void
    {
        $siteId = Site::claesenId();
        SiteSetting::query()->create(['site_id' => $siteId, 'key' => 'hours', 'type' => 'translatable', 'value' => ['nl' => 'Op afspraak']]);
        Queue::fake();

        $cleared = SiteSetting::saveSourceText($siteId, 'hours', '');

        $this->assertSame([], $cleared->fresh()->getTranslations('value'));
        Queue::assertNotPushed(TranslateModelAttributesJob::class);
    }

    /** CLA-850: a stored value with surrounding spaces does not leave the unsaved-changes bar on. */
    public function test_a_stored_value_with_surrounding_spaces_is_not_an_unsaved_change(): void
    {
        $this->onPanel('admin');
        SiteSetting::query()->create(['site_id' => Site::claesenId(), 'key' => 'hours', 'type' => 'translatable', 'value' => ['nl' => '  Op afspraak  ']]);

        $this->assertFalse(Livewire::test(OpeningHoursSettingsPage::class)->instance()->hasUnsavedChanges());
    }

    /** CLA-850: Translation review names the setting (hours, address_country), not only its id. */
    public function test_translation_review_shows_the_setting_key(): void
    {
        $this->onPanel('admin');
        $hours = SiteSetting::query()->create(['site_id' => Site::claesenId(), 'key' => 'hours', 'type' => 'translatable', 'value' => ['nl' => 'Op afspraak', 'en' => 'By appointment']]);
        app(\Modules\Intelligence\Services\TranslationStateService::class)
            ->recordState($hours, 'value', 'en', TranslationState::STATUS_MACHINE, 'nl');

        Livewire::test(\App\Filament\Clusters\Website\Pages\TranslationReviewPage::class)
            ->assertSee('SiteSetting #'.$hours->id.' · hours');
    }
}
