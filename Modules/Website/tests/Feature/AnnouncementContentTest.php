<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Site;
use Modules\Website\Models\Announcement;
use Tests\TestCase;

/**
 * CLA-790 — the fields that let the public site render an announcement as a
 * top bar or as a scroll-triggered modal (odd/tasks/cla-790-announcements-modal.md, S1).
 */
final class AnnouncementContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_row_stored_before_cla_790_reads_back_as_a_dismissible_bar_with_the_defaults(): void
    {
        $siteId = Announcement::factory()->make()->site_id;

        // Raw insert with only the pre-CLA-790 columns, like every existing row.
        $id = DB::table('website_announcements')->insertGetId([
            'site_id' => $siteId,
            'message' => json_encode(['nl' => 'Gesloten']),
            'status' => Announcement::STATUS_PUBLISHED,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $announcement = Announcement::query()->findOrFail($id);

        $this->assertSame(Announcement::TYPE_BAR, $announcement->type);
        $this->assertSame(40, $announcement->trigger_scroll);
        $this->assertTrue($announcement->dismissible);
        $this->assertSame(0, $announcement->priority);
        $this->assertNull($announcement->cta_url);
        $this->assertSame([], $announcement->getTranslations('title'));
        $this->assertSame([], $announcement->getTranslations('cta_label'));
    }

    public function test_a_new_announcement_defaults_to_a_bar(): void
    {
        $announcement = Announcement::factory()->create()->refresh();

        $this->assertSame(Announcement::TYPE_BAR, $announcement->type);
        $this->assertSame(40, $announcement->trigger_scroll);
        $this->assertTrue($announcement->dismissible);
        $this->assertSame(0, $announcement->priority);
    }

    public function test_cta_new_tab_is_a_boolean_that_defaults_to_false(): void
    {
        $announcement = Announcement::factory()->create()->refresh();
        $this->assertFalse($announcement->cta_new_tab);

        $announcement->update(['cta_new_tab' => 1]);
        $this->assertTrue($announcement->refresh()->cta_new_tab);
    }

    public function test_a_bar_keeps_its_cta_and_new_tab_flag_when_saved(): void
    {
        $bar = Announcement::factory()->create([
            'type' => Announcement::TYPE_BAR,
            'title' => ['nl' => 'Weg'],
            'cta_label' => ['nl' => 'Meer'],
            'cta_url' => '/contact/',
            'cta_new_tab' => true,
        ])->refresh();

        $this->assertSame([], $bar->getTranslations('title'));
        $this->assertSame('Meer', $bar->getTranslation('cta_label', 'nl'));
        $this->assertSame('/contact/', $bar->cta_url);
        $this->assertTrue($bar->cta_new_tab);
    }

    public function test_switching_a_modal_to_a_bar_keeps_the_cta_and_flag(): void
    {
        $modal = Announcement::factory()->modal()->create([
            'cta_label' => ['nl' => 'Meer'],
            'cta_url' => '/contact/',
            'cta_new_tab' => true,
        ]);

        $modal->update(['type' => Announcement::TYPE_BAR]);
        $modal->refresh();

        $this->assertSame([], $modal->getTranslations('title'));
        $this->assertSame('Meer', $modal->getTranslation('cta_label', 'nl'));
        $this->assertSame('/contact/', $modal->cta_url);
        $this->assertTrue($modal->cta_new_tab);
    }

    public function test_title_and_cta_label_are_translatable_per_locale(): void
    {
        $announcement = Announcement::factory()->modal()->create([
            'title' => ['nl' => 'Subsidie 2027', 'fr' => 'Subside 2027', 'en' => 'Grant 2027', 'de' => 'Zuschuss 2027'],
            'cta_label' => ['nl' => 'Gratis lichtstudie', 'fr' => 'Étude gratuite'],
            'cta_url' => '/contact/',
        ])->refresh();

        $this->assertSame(Announcement::TYPE_MODAL, $announcement->type);
        $this->assertSame('Subside 2027', $announcement->getTranslation('title', 'fr'));
        $this->assertSame('Zuschuss 2027', $announcement->getTranslation('title', 'de'));
        $this->assertSame('Gratis lichtstudie', $announcement->getTranslation('cta_label', 'nl'));
        $this->assertSame('Étude gratuite', $announcement->getTranslation('cta_label', 'fr'));
        $this->assertSame('/contact/', $announcement->cta_url);
    }

    public function test_message_html_is_reduced_to_the_basic_rich_text_allow_list_in_every_locale(): void
    {
        $dirty = '<p>Hi <strong>bold</strong> <em>it</em> <b>b</b> <i>i</i></p>'
            .'<ul><li>one</li></ul><ol><li>two</li></ol>'
            .'<p><a href="/contact/">rel</a> <a href="https://claesen.be/x">abs</a> <a href="mailto:info@claesen.be">mail</a></p>'
            .'<script>alert(1)</script>'
            .'<p onclick="steal()" style="color:red"><a href="javascript:alert(1)">bad</a></p>'
            .'<img src="x" onerror="alert(1)">'
            .'<h1>Heading text</h1><span>span text</span>';

        $announcement = Announcement::factory()->create([
            'message' => ['nl' => $dirty, 'fr' => '<p>Bonjour<script>x()</script></p>'],
        ])->refresh();

        $nl = $announcement->getTranslation('message', 'nl');

        foreach ([
            '<strong>bold</strong>', '<em>it</em>', '<b>b</b>', '<i>i</i>',
            '<ul><li>one</li></ul>', '<ol><li>two</li></ol>',
            '<a href="/contact/">rel</a>', '<a href="https://claesen.be/x">abs</a>',
            '<a href="mailto:info&#64;claesen.be">mail</a>', // the sanitizer encodes @ as an HTML entity (same link)
            // Disallowed wrappers lose their tag but keep their text.
            'Heading text', 'span text',
        ] as $kept) {
            $this->assertStringContainsString($kept, $nl);
        }

        foreach (['<script', 'alert(1)', 'javascript:', 'onclick', 'style=', '<img', 'onerror', '<h1', '<span'] as $gone) {
            $this->assertStringNotContainsString($gone, $nl);
        }

        $this->assertSame('<p>Bonjour</p>', $announcement->getTranslation('message', 'fr'));
    }

    public function test_plain_text_messages_are_kept_as_they_are(): void
    {
        $announcement = Announcement::factory()->create([
            'message' => ['nl' => 'Gesloten tijdens de feestdagen'],
        ])->refresh();

        $this->assertSame('Gesloten tijdens de feestdagen', $announcement->getTranslation('message', 'nl'));
    }

    public function test_the_image_collection_holds_one_file_with_the_site_image_conversions(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $announcement = Announcement::factory()->modal()->create();
        $announcement->addMedia(UploadedFile::fake()->image('first.jpg', 800, 600))->toMediaCollection(Announcement::IMAGE_COLLECTION);
        $announcement->addMedia(UploadedFile::fake()->image('second.jpg', 800, 600))->toMediaCollection(Announcement::IMAGE_COLLECTION);

        $announcement->refresh();

        $this->assertCount(1, $announcement->getMedia(Announcement::IMAGE_COLLECTION));
        $this->assertSame('local', $announcement->getFirstMedia(Announcement::IMAGE_COLLECTION)->disk);
        $this->assertStringEndsWith('second-optimized.webp', $announcement->getFirstMediaUrl(Announcement::IMAGE_COLLECTION, 'optimized'));
        $this->assertStringEndsWith('second-optimized_avif.avif', $announcement->getFirstMediaUrl(Announcement::IMAGE_COLLECTION, 'optimized_avif'));
        $this->assertStringEndsWith('second-thumb.webp', $announcement->getFirstMediaUrl(Announcement::IMAGE_COLLECTION, 'thumb'));
        $this->assertSame(Site::CLAESEN_KEY, Site::query()->find($announcement->site_id)->key);
    }

    public function test_switching_a_modal_to_a_bar_drops_its_title_so_the_bar_is_never_served_one(): void
    {
        $announcement = Announcement::factory()->modal()->published()->create([
            'title' => ['nl' => 'Subsidie 2027', 'fr' => 'Subside 2027'],
        ]);

        $announcement->update(['type' => Announcement::TYPE_BAR]);

        $this->assertSame([], $announcement->refresh()->getTranslations('title'));

        $item = $this->getJson('/v1/website/announcements', ['Accept-Language' => 'nl'])
            ->assertOk()
            ->json('data.0');

        $this->assertSame(Announcement::TYPE_BAR, $item['type']);
        $this->assertArrayNotHasKey('title', $item);
    }

    public function test_the_feed_includes_the_exact_expiry_second_and_orders_equal_priorities_by_id(): void
    {
        $this->travelTo(now()->startOfSecond());

        $first = Announcement::factory()->published()->create([
            'priority' => 10,
            'starts_at' => now()->addMonth(),
            'ends_at' => now(),
        ]);
        $second = Announcement::factory()->published()->create(['priority' => 10]);
        Announcement::factory()->published()->create(['priority' => 100, 'ends_at' => now()->subSecond()]);

        $response = $this->getJson('/v1/website/announcements')->assertOk();

        $this->assertSame([$first->id, $second->id], array_column($response->json('data'), 'id'));
    }

    public function test_an_own_site_cta_url_is_stored_as_a_path_for_bar_and_modal(): void
    {
        config(['website.own_hosts' => ['stage.claesen.test']]);
        Site::query()->whereKey(Site::claesenId())->update(['domain' => 'claesen.be']);

        foreach ([Announcement::TYPE_BAR, Announcement::TYPE_MODAL] as $type) {
            $own = Announcement::factory()->create(['type' => $type, 'cta_url' => 'https://www.claesen.be/contact/'])->refresh();
            $stage = Announcement::factory()->create(['type' => $type, 'cta_url' => 'https://stage.claesen.test/contact/?a=1#x'])->refresh();
            $external = Announcement::factory()->create(['type' => $type, 'cta_url' => 'https://example.com/contact/'])->refresh();

            $this->assertSame('/contact/', $own->cta_url);
            $this->assertSame('/contact/?a=1#x', $stage->cta_url);
            $this->assertSame('https://example.com/contact/', $external->cta_url);
        }
    }

    public function test_updating_a_cta_url_to_an_own_host_url_stores_the_path(): void
    {
        Site::query()->whereKey(Site::claesenId())->update(['domain' => 'claesen.be']);
        $announcement = Announcement::factory()->create(['cta_url' => 'https://example.com/']);

        $announcement->update(['cta_url' => 'https://claesen.be']);

        $this->assertSame('/', $announcement->refresh()->cta_url);
    }
}
