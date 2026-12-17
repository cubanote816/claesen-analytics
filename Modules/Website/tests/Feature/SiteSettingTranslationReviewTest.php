<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Models\SiteSetting;
use Tests\TestCase;

/**
 * CLA-823 T1 (S2 S3 S4): a `translatable` site setting (hours, address_country) is typed ONCE; the
 * engine detects the language, relocates the text to its locale and translates the other three;
 * the translations wait in Translation review and /v1/website/settings serves a locale only when
 * it is the human source or an approved translation.
 */
final class SiteSettingTranslationReviewTest extends TestCase
{
    use RefreshDatabase;

    private function bertelsSite(): Site
    {
        $organization = Organization::factory()->create(['slug' => 'electro-bertels']);

        return Site::factory()->create([
            'organization_id' => $organization->id,
            'key' => 'electro-bertels',
            'status' => Site::STATUS_ACTIVE,
        ]);
    }

    private function setting(int $siteId, string $key, string $type, mixed $value): SiteSetting
    {
        return SiteSetting::query()->create(['site_id' => $siteId, 'key' => $key, 'type' => $type, 'value' => $value]);
    }

    private function state(SiteSetting $setting, string $locale, string $status, string $source = 'nl'): void
    {
        app(TranslationStateService::class)->recordState($setting, 'value', $locale, $status, $source);
    }

    /** @return array<string, mixed> */
    private function fourLocales(): array
    {
        return ['nl' => 'Ma-Vr 8-17u', 'en' => 'Mon-Fri 8-5', 'fr' => 'Lu-Ve 8-17h', 'de' => 'Mo-Fr 8-17 Uhr'];
    }

    // ─── Engine wiring (S2/S3) ────────────────────────────────────────────────

    public function test_only_translatable_keys_ever_reach_the_translator(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();

        $this->setting($siteId, 'phone', SiteSetting::TYPE_TEXT, '+32 111');
        $this->setting($siteId, 'social_links', SiteSetting::TYPE_JSON, [['platform' => 'x', 'url' => 'https://x.test']]);
        $this->setting($siteId, 'opening_hours', SiteSetting::TYPE_JSON, [['day_key' => 'monday', 'hours' => null]]);

        Queue::assertNothingPushed();

        $phone = SiteSetting::query()->where('key', 'phone')->firstOrFail();
        $phone->update(['value' => '+32 999']);

        Queue::assertNothingPushed();
        $this->assertSame([], $phone->getAiTranslatableAttributes());
    }

    public function test_a_translatable_key_is_queued_with_the_value_attribute_and_source_relocation(): void
    {
        Queue::fake();
        app()->setLocale('nl');

        $setting = $this->setting(Site::claesenId(), 'hours', SiteSetting::TYPE_TRANSLATABLE, ['nl' => 'Ma-Vr 8-17u']);

        Queue::assertPushed(
            TranslateModelAttributesJob::class,
            fn (TranslateModelAttributesJob $job): bool => (fn () => $this->modelClass === SiteSetting::class
                && $this->modelId === $setting->id
                && $this->attributes === ['value']
                && $this->sourceLocale === 'nl'
                && $this->relocateSource === true)->call($job),
        );
    }

    public function test_saving_a_source_text_replaces_the_old_translations_and_their_states(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();
        $setting = $this->setting($siteId, 'hours', SiteSetting::TYPE_TRANSLATABLE, $this->fourLocales());
        $this->state($setting, 'en', TranslationState::STATUS_REVIEWED);
        $this->state($setting, 'fr', TranslationState::STATUS_MACHINE);

        SiteSetting::saveSourceText($siteId, 'hours', 'Ma-Vr 9-18u');

        $fresh = $setting->fresh();
        $this->assertSame(['nl' => 'Ma-Vr 9-18u'], $fresh->value);
        $this->assertSame(0, TranslationState::query()->where('translatable_id', $setting->id)->count());
        $this->assertSame('nl', $fresh->sourceLocale());
        $this->assertSame('Ma-Vr 9-18u', $fresh->sourceText());
        Queue::assertPushed(TranslateModelAttributesJob::class);
    }

    public function test_a_detected_language_is_relocated_and_the_other_three_are_translated_into_review(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();
        $text = 'Open van maandag tot en met vrijdag';

        // The editor's panel language is English; the text is Dutch.
        app()->setLocale('en');
        SiteSetting::saveSourceText($siteId, 'address_country', $text);

        $setting = SiteSetting::query()->where('key', 'address_country')->firstOrFail();
        $this->assertSame(['en' => $text], $setting->value);

        /** @var TranslateModelAttributesJob $job */
        $job = Queue::pushed(TranslateModelAttributesJob::class)->last();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturn([
            'detected_locale' => 'nl',
            'detected_confidence' => 'high',
            'translations' => ['nl' => 'echo', 'fr' => 'Ouvert du lundi au vendredi', 'de' => 'Montag bis Freitag geöffnet'],
        ]);
        $job->handle($gemini);
        // The relocation follow-up (source = nl) translates the panel slot.
        Queue::fake();
        $gemini->shouldReceive('translateAndDetect')->andReturn([
            'detected_locale' => 'nl',
            'detected_confidence' => 'high',
            'translations' => ['en' => 'Open Monday to Friday'],
        ]);
        (new TranslateModelAttributesJob(SiteSetting::class, $setting->id, ['value'], 'nl'))->handle($gemini);

        $fresh = $setting->fresh();
        $this->assertEquals([
            'en' => 'Open Monday to Friday',
            'nl' => $text,
            'fr' => 'Ouvert du lundi au vendredi',
            'de' => 'Montag bis Freitag geöffnet',
        ], $fresh->value);
        $this->assertSame('nl', $fresh->sourceLocale());
        $this->assertSame($text, $fresh->sourceText());

        $states = TranslationState::query()->where('translatable_id', $setting->id)->pluck('status', 'locale')->all();
        ksort($states);
        $this->assertSame(['de' => 'machine', 'en' => 'machine', 'fr' => 'machine'], $states);
        $this->assertSame($siteId, (int) TranslationState::query()->where('translatable_id', $setting->id)->value('site_id'));
    }

    public function test_the_source_locale_of_a_row_without_a_known_source_is_nl_else_the_first_filled(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();

        $legacy = $this->setting($siteId, 'hours', SiteSetting::TYPE_TRANSLATABLE, $this->fourLocales());
        $this->assertSame('nl', $legacy->sourceLocale());
        $this->assertSame('Ma-Vr 8-17u', $legacy->sourceText());

        $noNl = $this->setting($siteId, 'address_country', SiteSetting::TYPE_TRANSLATABLE, ['nl' => '', 'fr' => 'Belgique', 'en' => 'Belgium']);
        $this->assertSame('fr', $noNl->sourceLocale());
        $this->assertSame('Belgique', $noNl->sourceText());

        $this->assertNull($this->setting($siteId, 'phone', SiteSetting::TYPE_TEXT, '+32 1')->sourceLocale());
    }

    public function test_the_review_default_is_review_and_the_translations_belong_to_the_panel_site(): void
    {
        $this->assertSame(SiteSetting::TRANSLATION_MODE_REVIEW, SiteSetting::translationMode());
    }

    // ─── GET /v1/website/settings (S4) ────────────────────────────────────────

    public function test_claesen_serves_only_source_or_approved_locales_and_falls_back_tolerantly(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();
        $this->setting($siteId, 'phone', SiteSetting::TYPE_TEXT, '+32 111');
        $hours = $this->setting($siteId, 'hours', SiteSetting::TYPE_TRANSLATABLE, $this->fourLocales());

        // BEFORE: no state rows = every locale was typed by a person.
        $before = $this->getJson('/v1/website/settings', ['Accept-Language' => 'en'])->assertOk();
        $before->assertExactJson(['data' => ['phone' => '+32 111', 'hours' => 'Mon-Fri 8-5']]);

        $this->state($hours, 'en', TranslationState::STATUS_MACHINE);
        $this->state($hours, 'fr', TranslationState::STATUS_REVIEWED);
        $this->state($hours, 'de', TranslationState::STATUS_NEEDS_REVIEW);

        // AFTER: en is an unapproved draft -> missing -> tolerant chain (nl); only phone/hours keys, same shape.
        $this->getJson('/v1/website/settings', ['Accept-Language' => 'en'])
            ->assertOk()->assertExactJson(['data' => ['phone' => '+32 111', 'hours' => 'Ma-Vr 8-17u']]);
        $this->getJson('/v1/website/settings', ['Accept-Language' => 'de'])
            ->assertExactJson(['data' => ['phone' => '+32 111', 'hours' => 'Ma-Vr 8-17u']]);
        // The source locale and an approved translation are served.
        $this->getJson('/v1/website/settings', ['Accept-Language' => 'nl'])
            ->assertExactJson(['data' => ['phone' => '+32 111', 'hours' => 'Ma-Vr 8-17u']]);
        $this->getJson('/v1/website/settings', ['Accept-Language' => 'fr'])
            ->assertExactJson(['data' => ['phone' => '+32 111', 'hours' => 'Lu-Ve 8-17h']]);

        // Approving en (what Translation review does) serves it.
        $this->state($hours, 'en', TranslationState::STATUS_PUBLISHED);
        $this->getJson('/v1/website/settings', ['Accept-Language' => 'en'])
            ->assertExactJson(['data' => ['phone' => '+32 111', 'hours' => 'Mon-Fri 8-5']]);
    }

    public function test_bertels_omits_a_locale_that_is_not_approved_instead_of_falling_back(): void
    {
        Queue::fake();
        $bertels = $this->bertelsSite();
        $this->setting($bertels->id, 'phone_display', SiteSetting::TYPE_TEXT, '014 81 30 80');
        $country = $this->setting($bertels->id, 'address_country', SiteSetting::TYPE_TRANSLATABLE, [
            'nl' => 'België', 'fr' => 'Belgique', 'en' => 'Belgium', 'de' => 'Belgien',
        ]);

        $before = $this->getJson('/v1/website/settings?site=electro-bertels', ['Accept-Language' => 'en'])->assertOk();
        $before->assertExactJson(['data' => ['phone_display' => '014 81 30 80', 'address_country' => 'Belgium']]);

        $this->state($country, 'en', TranslationState::STATUS_MACHINE);
        $this->state($country, 'fr', TranslationState::STATUS_REVIEWED);
        $this->state($country, 'de', TranslationState::STATUS_FAILED);

        // Strict site: the unapproved locale is OMITTED (never Dutch), nothing else moves.
        $this->getJson('/v1/website/settings?site=electro-bertels', ['Accept-Language' => 'en'])
            ->assertExactJson(['data' => ['phone_display' => '014 81 30 80']]);
        $this->getJson('/v1/website/settings?site=electro-bertels', ['Accept-Language' => 'de'])
            ->assertExactJson(['data' => ['phone_display' => '014 81 30 80']]);
        $this->getJson('/v1/website/settings?site=electro-bertels', ['Accept-Language' => 'fr'])
            ->assertExactJson(['data' => ['phone_display' => '014 81 30 80', 'address_country' => 'Belgique']]);
        $this->getJson('/v1/website/settings?site=electro-bertels', ['Accept-Language' => 'nl'])
            ->assertExactJson(['data' => ['phone_display' => '014 81 30 80', 'address_country' => 'België']]);
    }

    public function test_non_translatable_keys_are_served_exactly_as_before(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();
        $this->setting($siteId, 'phone', SiteSetting::TYPE_TEXT, '+32 111');
        $this->setting($siteId, 'social_links', SiteSetting::TYPE_JSON, [['platform' => 'facebook', 'url' => 'https://fb.test']]);
        $this->setting($siteId, 'founded_year', SiteSetting::TYPE_JSON, 1977);
        $this->setting($siteId, 'vat_number', SiteSetting::TYPE_TEXT, '   ');
        // A stray translation state on a non-translatable row must not gate anything.
        $phone = SiteSetting::query()->where('key', 'phone')->firstOrFail();
        $this->state($phone, 'en', TranslationState::STATUS_MACHINE);

        foreach (['nl', 'en', 'fr', 'de'] as $locale) {
            $this->getJson('/v1/website/settings', ['Accept-Language' => $locale])->assertExactJson(['data' => [
                'phone' => '+32 111',
                'social_links' => [['platform' => 'facebook', 'url' => 'https://fb.test']],
                'founded_year' => 1977,
            ]]);
        }
    }

    // ─── Verifier regressions (CLA-823 T1 blockers 1–3) ───────────────────────

    public function test_bertels_omits_locale_before_job_runs_and_when_failed_slot_is_empty(): void
    {
        Queue::fake();
        $bertels = $this->bertelsSite();
        $this->setting($bertels->id, 'phone_display', SiteSetting::TYPE_TEXT, '014 81 30 80');

        // Right after saveSourceText(): only nl exists, job has not run yet.
        app()->setLocale('nl');
        $country = SiteSetting::saveSourceText($bertels->id, 'address_country', 'België');

        $this->getJson('/v1/website/settings?site=electro-bertels', ['Accept-Language' => 'fr'])
            ->assertOk()
            ->assertExactJson(['data' => ['phone_display' => '014 81 30 80']]);

        // Provider failure records STATUS_FAILED without populating value['fr'].
        $this->state($country, 'fr', TranslationState::STATUS_FAILED, 'nl');

        $this->getJson('/v1/website/settings?site=electro-bertels', ['Accept-Language' => 'fr'])
            ->assertOk()
            ->assertExactJson(['data' => ['phone_display' => '014 81 30 80']]);

        $this->getJson('/v1/website/settings?site=electro-bertels', ['Accept-Language' => 'nl'])
            ->assertOk()
            ->assertExactJson(['data' => ['phone_display' => '014 81 30 80', 'address_country' => 'België']]);
    }

    public function test_claesen_never_falls_back_to_unapproved_nl_when_source_is_french(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();
        $hours = $this->setting($siteId, 'hours', SiteSetting::TYPE_TRANSLATABLE, [
            'fr' => 'Sur rendez-vous',
            'nl' => 'Op afspraak',
            'en' => 'By appointment',
        ]);
        $this->state($hours, 'nl', TranslationState::STATUS_MACHINE, 'fr');
        $this->state($hours, 'en', TranslationState::STATUS_MACHINE, 'fr');

        $this->getJson('/v1/website/settings', ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertExactJson(['data' => ['hours' => 'Sur rendez-vous']]);

        $this->getJson('/v1/website/settings', ['Accept-Language' => 'nl'])
            ->assertOk()
            ->assertExactJson(['data' => ['hours' => 'Sur rendez-vous']]);
    }

    public function test_all_unapproved_stated_slots_never_serve_any_value(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();
        $hours = $this->setting($siteId, 'hours', SiteSetting::TYPE_TRANSLATABLE, [
            'nl' => 'Draft NL',
            'en' => 'Draft EN',
        ]);
        $this->state($hours, 'nl', TranslationState::STATUS_NEEDS_REVIEW, 'en');
        $this->state($hours, 'en', TranslationState::STATUS_MACHINE, 'nl');

        $this->getJson('/v1/website/settings', ['Accept-Language' => 'nl'])
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_short_country_name_relocates_to_detected_locale(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();

        app()->setLocale('en');
        $setting = SiteSetting::saveSourceText($siteId, 'address_country', 'Belgique');
        /** @var TranslateModelAttributesJob $job */
        $job = Queue::pushed(TranslateModelAttributesJob::class)->last();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturn([
            'detected_locale' => 'fr',
            'detected_confidence' => 'high',
            'translations' => ['nl' => 'België', 'fr' => 'Belgique', 'de' => 'Belgien'],
        ]);
        $job->handle($gemini);

        $fresh = $setting->fresh();
        $this->assertSame('fr', $fresh->sourceLocale());
        $this->assertSame('Belgique', $fresh->sourceText());
        Queue::assertPushed(
            TranslateModelAttributesJob::class,
            fn (TranslateModelAttributesJob $followUp): bool => (fn () => $this->sourceLocale === 'fr')->call($followUp),
        );
    }

    public function test_site_setting_seeder_queues_no_translation_jobs(): void
    {
        Queue::fake();
        $this->bertelsSite();

        $this->seed(\Modules\Website\Database\Seeders\SiteSettingSeeder::class);

        Queue::assertNothingPushed();
    }

    /**
     * CLA-850: an empty failed locale on Claesen falls back by PublicLocalePolicy (nl, then en, then
     * the first served one), never by the app's fallback_locale setting.
     */
    public function test_claesen_falls_back_nl_then_en_when_the_requested_locale_failed_empty(): void
    {
        Queue::fake();
        $siteId = Site::claesenId();
        $hours = $this->setting($siteId, 'hours', SiteSetting::TYPE_TRANSLATABLE, [
            'nl' => 'Op afspraak',
            'en' => 'By appointment',
        ]);
        $this->state($hours, 'en', TranslationState::STATUS_REVIEWED, 'nl');
        $this->state($hours, 'fr', TranslationState::STATUS_FAILED, 'nl');

        config(['app.fallback_locale' => 'en']);
        $this->getJson('/v1/website/settings', ['Accept-Language' => 'fr'])
            ->assertOk()
            ->assertExactJson(['data' => ['hours' => 'Op afspraak']]);
    }
}
