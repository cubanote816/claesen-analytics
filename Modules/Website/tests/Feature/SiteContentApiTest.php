<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Site;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Models\Announcement;
use Modules\Website\Models\SiteSetting;
use Tests\TestCase;

/**
 * F3/CLA-469 of the multi-organization program — docs/ai/adr-multi-organization.md.
 *
 * End-to-end HTTP coverage of Modules\Website\Http\Controllers\SiteContentController,
 * following the same pattern as CLA-471's PublicApiSiteScopingTest (ResolveRequestSite
 * on the real /v1/website/* routes).
 */
final class SiteContentApiTest extends TestCase
{
    use InteractsWithOrganizationFixtures;
    use RefreshDatabase;

    public function test_settings_endpoint_returns_only_whitelisted_keys_with_resolved_values(): void
    {
        SiteSetting::factory()->create(['key' => 'phone', 'value' => '+32 111', 'type' => SiteSetting::TYPE_TEXT]);
        SiteSetting::factory()->create([
            'key' => 'hours',
            'value' => ['nl' => 'Ma-Vr: 9-17u', 'en' => 'Mon-Fri: 9am-5pm'],
            'type' => SiteSetting::TYPE_TRANSLATABLE,
        ]);

        $response = $this->getJson('/v1/website/settings')->assertOk();

        $response->assertJsonPath('data.phone', '+32 111');
        $response->assertJsonStructure(['data' => ['phone', 'hours']]);

        // Never leaks id/site_id/type/timestamps or any Site model field.
        $body = $response->json();
        $this->assertArrayNotHasKey('id', $body['data']);
        $this->assertStringNotContainsString('webhook', $response->getContent());
        $this->assertStringNotContainsString('secret', $response->getContent());
    }

    public function test_settings_endpoint_resolves_translatable_value_for_the_current_locale(): void
    {
        SiteSetting::factory()->create([
            'key' => 'hours',
            'value' => ['nl' => 'Ma-Vr: 9-17u', 'en' => 'Mon-Fri: 9am-5pm'],
            'type' => SiteSetting::TYPE_TRANSLATABLE,
        ]);

        $this->getJson('/v1/website/settings', ['Accept-Language' => 'nl'])
            ->assertOk()
            ->assertJsonPath('data.hours', 'Ma-Vr: 9-17u');
    }

    public function test_announcements_endpoint_returns_published_items_that_have_not_expired_including_scheduled_ones(): void
    {
        $low = Announcement::factory()->published()->create(['message' => ['en' => 'Low'], 'priority' => 1]);
        $high = Announcement::factory()->published()->create(['message' => ['en' => 'High'], 'priority' => 10]);
        $scheduled = Announcement::factory()->published()->create([
            'message' => ['en' => 'Not yet started'],
            'starts_at' => now()->addDay(),
            'priority' => 5,
        ]);
        $tie = Announcement::factory()->published()->create(['message' => ['en' => 'Tie'], 'priority' => 1]);
        Announcement::factory()->create(['message' => ['en' => 'Draft notice'], 'priority' => 99]);
        Announcement::factory()->archived()->create(['message' => ['en' => 'Archived notice'], 'priority' => 99]);
        Announcement::factory()->published()->create([
            'message' => ['en' => 'Already ended'],
            'ends_at' => now()->subDay(),
            'priority' => 99,
        ]);

        $response = $this->getJson('/v1/website/announcements')->assertOk();

        $this->assertSame(
            [$high->id, $scheduled->id, $low->id, $tie->id],
            collect($response->json('data'))->pluck('id')->all()
        );
        $response->assertJsonPath('data.1.message', 'Not yet started');
    }

    public function test_a_bar_announcement_exposes_only_the_bar_fields(): void
    {
        Announcement::factory()->published()->create(['message' => ['en' => '<p>Closed</p>']]);

        $item = $this->getJson('/v1/website/announcements')->assertOk()->json('data.0');

        $keys = array_keys($item);
        sort($keys);
        $expected = ['id', 'type', 'message', 'starts_at', 'ends_at', 'dismissible'];
        sort($expected);
        $this->assertSame($expected, $keys);
        $this->assertSame('bar', $item['type']);
        $this->assertTrue($item['dismissible']);
        foreach (['site_id', 'status', 'priority', 'created_at'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $item);
        }
    }

    public function test_a_modal_announcement_exposes_all_fields_in_the_requested_locale(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $modal = Announcement::factory()->published()->create([
            'type' => Announcement::TYPE_MODAL,
            'title' => ['nl' => 'Subsidie 2027', 'fr' => 'Subvention 2027'],
            'message' => ['nl' => '<p>Vraag aan</p>', 'fr' => '<p>Demandez</p>'],
            'cta_label' => ['nl' => 'Gratis lichtstudie', 'fr' => 'Etude gratuite'],
            'cta_url' => '/contact/',
            'trigger_scroll' => 55,
            'dismissible' => false,
        ]);
        $modal->addMedia(UploadedFile::fake()->image('promo.jpg', 800, 600))
            ->toMediaCollection(Announcement::IMAGE_COLLECTION);

        $fr = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'fr'])->assertOk()->json('data.0');
        $this->assertSame('modal', $fr['type']);
        $this->assertSame('Subvention 2027', $fr['title']);
        $this->assertSame('<p>Demandez</p>', $fr['message']);
        $this->assertSame('Etude gratuite', $fr['cta_label']);
        $this->assertSame('/contact/', $fr['cta_url']);
        $this->assertSame(55, $fr['trigger_scroll']);
        $this->assertFalse($fr['dismissible']);
        $this->assertStringEndsWith('-optimized.webp', $fr['image']['optimized']);
        $this->assertStringEndsWith('.avif', $fr['image']['optimized_avif']);
        $this->assertStringEndsWith('-thumb.webp', $fr['image']['thumb']);
        $this->assertSame(['optimized', 'optimized_avif', 'thumb'], collect(array_keys($fr['image']))->sort()->values()->all());

        $nl = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'nl'])->assertOk()->json('data.0');
        $this->assertSame('Subsidie 2027', $nl['title']);
        $this->assertSame('<p>Vraag aan</p>', $nl['message']);
        $this->assertSame('Gratis lichtstudie', $nl['cta_label']);
        $this->assertSame(55, $nl['trigger_scroll']);
    }

    public function test_bar_and_modal_with_a_cta_serve_the_new_tab_flag_as_a_boolean(): void
    {
        Announcement::factory()->published()->create([
            'message' => ['en' => 'Bar'],
            'cta_label' => ['en' => 'Go'],
            'cta_url' => '/contact/',
            'cta_new_tab' => true,
            'priority' => 2,
        ]);
        Announcement::factory()->published()->modal()->create([
            'title' => ['en' => 'Modal'],
            'message' => ['en' => 'Modal text'],
            'cta_label' => ['en' => 'Go'],
            'cta_url' => 'https://claesen.be/x',
            'cta_new_tab' => false,
            'priority' => 1,
        ]);

        $data = $this->getJson('/v1/website/announcements')->assertOk()->json('data');

        $this->assertSame('bar', $data[0]['type']);
        $this->assertSame('Go', $data[0]['cta_label']);
        $this->assertSame('/contact/', $data[0]['cta_url']);
        $this->assertTrue($data[0]['cta_new_tab']);
        $this->assertSame('modal', $data[1]['type']);
        $this->assertSame('Go', $data[1]['cta_label']);
        $this->assertSame('https://claesen.be/x', $data[1]['cta_url']);
        $this->assertFalse($data[1]['cta_new_tab']);
    }

    public function test_an_announcement_without_a_cta_does_not_serve_the_new_tab_flag(): void
    {
        Announcement::factory()->published()->create(['message' => ['en' => 'Bar'], 'cta_new_tab' => true]);

        $item = $this->getJson('/v1/website/announcements')->assertOk()->json('data.0');

        $this->assertArrayNotHasKey('cta_new_tab', $item);
    }

    public function test_a_row_stored_before_cla_790_is_served_as_a_dismissible_bar(): void
    {
        $siteId = Site::query()->where('key', Site::CLAESEN_KEY)->value('id')
            ?? Site::factory()->create(['key' => Site::CLAESEN_KEY])->id;

        DB::table('website_announcements')->insert([
            'site_id' => $siteId,
            'message' => json_encode(['en' => 'Legacy notice']),
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $item = $this->getJson('/v1/website/announcements')->assertOk()->json('data.0');

        $this->assertSame('bar', $item['type']);
        $this->assertTrue($item['dismissible']);
        $this->assertSame('Legacy notice', $item['message']);
        $this->assertArrayNotHasKey('trigger_scroll', $item);
    }

    public function test_settings_response_is_cached_and_invalidated_on_save(): void
    {
        $setting = SiteSetting::factory()->create(['key' => 'phone', 'value' => '+32 111', 'type' => SiteSetting::TYPE_TEXT]);

        $this->getJson('/v1/website/settings')->assertJsonPath('data.phone', '+32 111');

        // Bypass the model's own cache-forgetting save() to prove the cache
        // really was populated (a raw DB write does not trigger the observer).
        DB::table('website_site_settings')->where('id', $setting->id)->update(['value' => json_encode('STALE')]);
        $this->getJson('/v1/website/settings')->assertJsonPath('data.phone', '+32 111');

        // A real model save() forgets the cache for this site.
        $setting->update(['value' => '+32 999']);
        $this->getJson('/v1/website/settings')->assertJsonPath('data.phone', '+32 999');
    }

    private function reviewAnnouncement(string $mode, ?string $frState): Announcement
    {
        Queue::fake();

        $announcement = Announcement::factory()->published()->create([
            'translation_mode' => $mode,
            'message' => ['nl' => 'Gesloten', 'fr' => 'Fermé'],
            'cta_label' => ['nl' => 'Contact', 'fr' => 'Contactez-nous'],
            'cta_url' => '/contact/',
        ]);

        if ($frState !== null) {
            foreach (['message', 'cta_label'] as $attribute) {
                app(TranslationStateService::class)->recordState($announcement, $attribute, 'fr', $frState, 'nl');
            }
        }

        return $announcement;
    }

    public function test_in_review_mode_an_unapproved_machine_translation_is_served_in_the_source_language(): void
    {
        $this->reviewAnnouncement('review', TranslationState::STATUS_MACHINE);

        $item = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'fr'])->assertOk()->json('data.0');

        $this->assertSame('Gesloten', $item['message']);
        $this->assertSame('Contact', $item['cta_label']);
        $this->assertArrayNotHasKey('translation_mode', $item);
    }

    public function test_in_review_mode_an_approved_translation_is_served(): void
    {
        $announcement = $this->reviewAnnouncement('review', TranslationState::STATUS_MACHINE);

        foreach ([TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED] as $status) {
            foreach (['message', 'cta_label'] as $attribute) {
                app(TranslationStateService::class)->recordState($announcement, $attribute, 'fr', $status, 'nl');
            }

            $item = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'fr'])->assertOk()->json('data.0');

            $this->assertSame('Fermé', $item['message'], $status);
            $this->assertSame('Contactez-nous', $item['cta_label'], $status);
        }
    }

    public function test_in_review_mode_a_value_without_a_translation_state_is_served_as_typed(): void
    {
        $this->reviewAnnouncement('review', null);

        $item = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'fr'])->assertOk()->json('data.0');

        $this->assertSame('Fermé', $item['message']);
    }

    public function test_in_review_mode_the_source_language_itself_is_served(): void
    {
        $this->reviewAnnouncement('review', TranslationState::STATUS_MACHINE);

        $item = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'nl'])->assertOk()->json('data.0');

        $this->assertSame('Gesloten', $item['message']);
    }

    public function test_a_human_edit_in_a_previously_machine_locale_is_the_source(): void
    {
        $announcement = $this->reviewAnnouncement('review', TranslationState::STATUS_MACHINE);

        app()->setLocale('fr');
        $announcement->setTranslation('message', 'fr', 'Nouveau texte');
        $announcement->setTranslation('cta_label', 'fr', 'Appelez-nous');
        $announcement->save();

        $state = TranslationState::query()->where('translatable_id', $announcement->id)
            ->where('attribute', 'message')->where('locale', 'fr')->firstOrFail();
        $this->assertSame(TranslationState::STATUS_REVIEWED, $state->status);
        $this->assertSame('fr', $state->source_locale);

        app()->setLocale('nl');
        $item = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'fr'])->assertOk()->json('data.0');

        $this->assertSame('Nouveau texte', $item['message']);
        $this->assertSame('Appelez-nous', $item['cta_label']);
    }

    public function test_a_human_edit_of_another_attribute_leaves_a_machine_locale_unapproved(): void
    {
        $announcement = $this->reviewAnnouncement('review', TranslationState::STATUS_MACHINE);

        app()->setLocale('fr');
        $announcement->update(['cta_url' => '/contact-us/']);

        app()->setLocale('nl');
        $item = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'fr'])->assertOk()->json('data.0');

        $this->assertSame('Gesloten', $item['message']);
    }

    public function test_every_unapproved_state_serves_the_source_language_in_review_mode(): void
    {
        $announcement = $this->reviewAnnouncement('review', TranslationState::STATUS_MACHINE);

        foreach ([
            TranslationState::STATUS_MACHINE,
            TranslationState::STATUS_STALE,
            TranslationState::STATUS_FAILED,
            TranslationState::STATUS_NEEDS_REVIEW,
        ] as $status) {
            foreach (['message', 'cta_label'] as $attribute) {
                app(TranslationStateService::class)->recordState($announcement, $attribute, 'fr', $status, 'nl');
            }
            Cache::flush();

            $item = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'fr'])->assertOk()->json('data.0');

            $this->assertSame('Gesloten', $item['message'], $status);
            $this->assertSame('Contact', $item['cta_label'], $status);
        }
    }

    public function test_in_auto_mode_the_machine_translation_is_served(): void
    {
        $this->reviewAnnouncement('auto', TranslationState::STATUS_MACHINE);

        $item = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'fr'])->assertOk()->json('data.0');

        $this->assertSame('Fermé', $item['message']);
        $this->assertSame('Contactez-nous', $item['cta_label']);
    }

    public function test_announcements_response_is_cached_and_invalidated_on_save(): void
    {
        $announcement = Announcement::factory()->published()->create(['message' => ['en' => 'First']]);

        $this->getJson('/v1/website/announcements')->assertJsonPath('data.0.message', 'First');

        $announcement->update(['message' => ['en' => 'Updated']]);
        $this->getJson('/v1/website/announcements')->assertJsonPath('data.0.message', 'Updated');
    }

    public function test_settings_and_announcements_are_isolated_per_site(): void
    {
        $this->enableOrganizationEnforcement();

        SiteSetting::factory()->create(['key' => 'phone', 'value' => '+32 CLAESEN', 'type' => SiteSetting::TYPE_TEXT]);
        Announcement::factory()->published()->create(['message' => ['en' => 'Claesen notice']]);

        $bertelsSite = $this->bertelsFixtureSite();
        SiteSetting::factory()->create([
            'site_id' => $bertelsSite->id,
            'key' => 'phone',
            'value' => '+32 BERTELS',
            'type' => SiteSetting::TYPE_TEXT,
        ]);
        Announcement::factory()->published()->create([
            'site_id' => $bertelsSite->id,
            'message' => ['en' => 'Bertels notice'],
        ]);

        $this->getJson('/v1/website/settings?site='.$bertelsSite->key)
            ->assertJsonPath('data.phone', '+32 BERTELS');

        $this->getJson('/v1/website/announcements?site='.$bertelsSite->key)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.message', 'Bertels notice');

        $this->getJson('/v1/website/settings')
            ->assertJsonPath('data.phone', '+32 CLAESEN');
    }

    // -------------------------------------------------------------------------
    // CLA-471 (found while verifying it) — same CLA-522 cache round-trip bug,
    // reproduced for real against config('cache.default')='database' (the
    // actual .env value; the test suite's default 'array' store never
    // serializes, which is exactly why this was invisible in CLA-469's
    // original closure) and fixed the same way: cache the plain array form,
    // rehydrate a real Collection/model on read.
    // -------------------------------------------------------------------------

    public function test_cached_settings_survive_the_serializable_classes_lockdown(): void
    {
        config(['cache.default' => 'database']);
        Cache::store('database')->flush();

        SiteSetting::factory()->create(['key' => 'phone', 'value' => '+32 111', 'type' => SiteSetting::TYPE_TEXT]);

        // 1st call populates the cache; 2nd call reads it back through the
        // real DatabaseStore::get() -> unserialize(..., allowed_classes: false)
        // path that breaks a cached Collection under Laravel 13.
        SiteSetting::cachedForCurrentSite();
        $cached = SiteSetting::cachedForCurrentSite();

        $this->assertInstanceOf(Collection::class, $cached);
        $this->assertInstanceOf(SiteSetting::class, $cached->first());
        $this->assertSame('+32 111', $cached->first()->resolvedValue());
    }

    public function test_cached_announcements_survive_the_serializable_classes_lockdown(): void
    {
        config(['cache.default' => 'database']);
        Cache::store('database')->flush();

        Announcement::factory()->published()->create(['message' => ['en' => 'Cache lockdown test']]);

        Announcement::cachedActiveForCurrentSite();
        $cached = Announcement::cachedActiveForCurrentSite();

        $this->assertInstanceOf(Collection::class, $cached);
        $this->assertInstanceOf(Announcement::class, $cached->first());
        $this->assertSame('Cache lockdown test', $cached->first()->message);
    }

    protected function tearDown(): void
    {
        Cache::flush();

        parent::tearDown();
    }
}
