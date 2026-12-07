<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\Resources\AnnouncementResource\Pages\CreateAnnouncement;
use App\Filament\Clusters\Website\Resources\AnnouncementResource\Pages\EditAnnouncement;
use App\Filament\Clusters\Website\Resources\AnnouncementResource\Pages\ListAnnouncements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Livewire\Livewire;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Website\Models\Announcement;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * F3/CLA-469 of the multi-organization program — docs/ai/adr-multi-organization.md.
 *
 * A real CRUD list (unlike the site settings pages' fixed slots) — see
 * AnnouncementResource's own docblock. Hardcoded to Claesen (CreateAnnouncement::
 * mutateFormDataBeforeCreate()) until Bertels has its own panel/resources.
 */
final class AnnouncementResourceFilamentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    public function test_list_page_renders_existing_announcements(): void
    {
        $this->actingAsSuperAdmin();
        Announcement::factory()->published()->create(['message' => ['en' => 'Hello there']]);

        Livewire::test(ListAnnouncements::class)
            ->assertOk()
            ->assertCanSeeTableRecords(Announcement::all());
    }

    public function test_creating_an_announcement_defaults_it_to_the_claesen_site(): void
    {
        $this->actingAsSuperAdmin();

        Livewire::test(CreateAnnouncement::class)
            ->fillForm([
                'message' => 'Closed for the holidays',
                'status' => Announcement::STATUS_DRAFT,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $announcement = Announcement::query()->firstOrFail();
        $this->assertSame(Site::claesenId(), $announcement->site_id);
        // RichEditor wraps plain text in a paragraph.
        $this->assertSame('Closed for the holidays', strip_tags($announcement->message));
        $this->assertSame(Announcement::STATUS_DRAFT, $announcement->status);
    }

    public function test_editing_an_announcement_hydrates_the_current_locale_translation_correctly(): void
    {
        $this->actingAsSuperAdmin();
        $announcement = Announcement::factory()->create([
            // Stored messages are sanitized HTML; the RichEditor must hydrate the
            // current locale's value as stored, not re-wrap it.
            'message' => ['nl' => '<p>Nederlandse tekst</p>', 'en' => '<p>English text</p>'],
        ]);

        app()->setLocale('nl');

        Livewire::test(EditAnnouncement::class, ['record' => $announcement->getKey()])
            ->assertFormSet(['message' => '<p>Nederlandse tekst</p>']);
    }

    public function test_updating_status_to_published_persists(): void
    {
        $this->actingAsSuperAdmin();
        $announcement = Announcement::factory()->create(['status' => Announcement::STATUS_DRAFT]);

        Livewire::test(EditAnnouncement::class, ['record' => $announcement->getKey()])
            ->fillForm(['status' => Announcement::STATUS_PUBLISHED])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(Announcement::STATUS_PUBLISHED, $announcement->fresh()->status);
    }

    public function test_creating_a_modal_without_a_title_fails_on_title(): void
    {
        $this->actingAsSuperAdmin();

        Livewire::test(CreateAnnouncement::class)
            ->fillForm(['type' => Announcement::TYPE_MODAL, 'message' => 'Hello', 'status' => Announcement::STATUS_DRAFT])
            ->call('create')
            ->assertHasFormErrors(['title' => 'required']);

        $this->assertSame(0, Announcement::query()->count());
    }

    public function test_creating_a_modal_with_a_title_persists_every_field(): void
    {
        $this->actingAsSuperAdmin();
        app()->setLocale('nl');

        Livewire::test(CreateAnnouncement::class)
            ->fillForm([
                'type' => Announcement::TYPE_MODAL,
                'title' => 'Subsidie 2027',
                'message' => '<p>Vraag nu aan</p>',
                'cta_label' => 'Gratis lichtstudie',
                'cta_url' => '/contact/',
                'trigger_scroll' => 55,
                'dismissible' => false,
                'priority' => 7,
                'status' => Announcement::STATUS_PUBLISHED,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $a = Announcement::query()->firstOrFail();
        $this->assertSame(Announcement::TYPE_MODAL, $a->type);
        $this->assertSame('Subsidie 2027', $a->getTranslation('title', 'nl'));
        $this->assertSame('Gratis lichtstudie', $a->getTranslation('cta_label', 'nl'));
        $this->assertSame('/contact/', $a->cta_url);
        $this->assertSame(55, $a->trigger_scroll);
        $this->assertFalse($a->dismissible);
        $this->assertSame(7, $a->priority);
    }

    public function test_creating_a_bar_with_a_cta_and_the_new_tab_toggle_persists_it(): void
    {
        $this->actingAsSuperAdmin();
        app()->setLocale('nl');

        Livewire::test(CreateAnnouncement::class)
            ->fillForm([
                'type' => Announcement::TYPE_BAR,
                'message' => 'Hi',
                'cta_label' => 'Go',
                'cta_url' => '/contact/',
                'cta_new_tab' => true,
                'status' => Announcement::STATUS_DRAFT,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $a = Announcement::query()->firstOrFail();
        $this->assertTrue($a->cta_new_tab);
        $this->assertSame('/contact/', $a->cta_url);
    }

    public function test_creating_with_an_own_host_cta_url_persists_the_path(): void
    {
        $this->actingAsSuperAdmin();
        app()->setLocale('nl');
        config(['website.own_hosts' => ['stage.claesen.test']]);

        Livewire::test(CreateAnnouncement::class)
            ->fillForm([
                'type' => Announcement::TYPE_BAR,
                'message' => 'Hi',
                'cta_label' => 'Go',
                'cta_url' => 'https://stage.claesen.test/contact/?a=1',
                'status' => Announcement::STATUS_DRAFT,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('/contact/?a=1', Announcement::query()->firstOrFail()->cta_url);
    }

    public function test_the_new_tab_toggle_is_present_for_bar_and_modal_and_defaults_off(): void
    {
        $this->actingAsSuperAdmin();

        foreach ([Announcement::TYPE_BAR, Announcement::TYPE_MODAL] as $type) {
            Livewire::test(CreateAnnouncement::class)
                ->fillForm(['type' => $type])
                ->assertFormFieldExists('cta_new_tab')
                ->assertFormFieldIsVisible('cta_new_tab')
                ->assertFormSet(['cta_new_tab' => false]);
        }
    }

    public function test_editing_keeps_the_new_tab_flag(): void
    {
        $this->actingAsSuperAdmin();
        $announcement = Announcement::factory()->create([
            'cta_label' => ['nl' => 'Go'],
            'cta_url' => '/contact/',
            'cta_new_tab' => true,
        ]);
        app()->setLocale('nl');

        Livewire::test(EditAnnouncement::class, ['record' => $announcement->getKey()])
            ->assertFormSet(['cta_new_tab' => true])
            ->fillForm(['status' => Announcement::STATUS_PUBLISHED])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($announcement->fresh()->cta_new_tab);
    }

    public function test_the_translation_mode_choice_is_present_for_bar_and_modal_defaults_to_auto_and_persists_review(): void
    {
        $this->actingAsSuperAdmin();

        foreach ([Announcement::TYPE_BAR, Announcement::TYPE_MODAL] as $type) {
            Livewire::test(CreateAnnouncement::class)
                ->fillForm(['type' => $type])
                ->assertFormFieldExists('translation_mode')
                ->assertFormFieldIsVisible('translation_mode')
                ->assertFormSet(['translation_mode' => 'auto']);
        }

        app()->setLocale('nl');

        Livewire::test(CreateAnnouncement::class)
            ->fillForm([
                'type' => Announcement::TYPE_BAR,
                'message' => 'Hi',
                'translation_mode' => 'review',
                'status' => Announcement::STATUS_DRAFT,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('review', Announcement::query()->firstOrFail()->translation_mode);
    }

    public function test_creating_a_bar_without_a_title_succeeds(): void
    {
        $this->actingAsSuperAdmin();

        Livewire::test(CreateAnnouncement::class)
            ->fillForm(['type' => Announcement::TYPE_BAR, 'message' => 'Closed', 'status' => Announcement::STATUS_DRAFT])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(Announcement::TYPE_BAR, Announcement::query()->firstOrFail()->type);
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function ctaUrls(): array
    {
        return [
            'https' => ['https://claesen.be/x', true],
            'http' => ['http://a.be', true],
            'mailto' => ['mailto:info@claesen.be', true],
            'relative' => ['/contact/', true],
            'javascript' => ['javascript:alert(1)', false],
            'protocol relative' => ['//evil.com', false],
            'no slash' => ['contact', false],
            'data' => ['data:text/html,x', false],
            'ftp' => ['ftp://x.be', false],
            'space' => ['/con tact', false],
        ];
    }

    #[DataProvider('ctaUrls')]
    public function test_cta_url_validation(string $url, bool $valid): void
    {
        $this->actingAsSuperAdmin();

        $test = Livewire::test(CreateAnnouncement::class)
            ->fillForm([
                'type' => Announcement::TYPE_BAR,
                'message' => 'Hi',
                'cta_label' => 'Go',
                'cta_url' => $url,
                'status' => Announcement::STATUS_DRAFT,
            ])
            ->call('create');

        if ($valid) {
            $test->assertHasNoFormErrors();
            $this->assertSame(1, Announcement::query()->count());
        } else {
            $test->assertHasFormErrors(['cta_url']);
            $this->assertSame(0, Announcement::query()->count());
        }
    }

    public function test_cta_label_and_url_require_each_other(): void
    {
        $this->actingAsSuperAdmin();

        Livewire::test(CreateAnnouncement::class)
            ->fillForm(['message' => 'Hi', 'cta_label' => 'Go', 'status' => Announcement::STATUS_DRAFT])
            ->call('create')
            ->assertHasFormErrors(['cta_url']);

        Livewire::test(CreateAnnouncement::class)
            ->fillForm(['message' => 'Hi', 'cta_url' => '/x/', 'status' => Announcement::STATUS_DRAFT])
            ->call('create')
            ->assertHasFormErrors(['cta_label']);

        $this->assertSame(0, Announcement::query()->count());
    }

    #[DataProvider('badScrolls')]
    public function test_trigger_scroll_out_of_range_is_rejected(int $value): void
    {
        $this->actingAsSuperAdmin();

        Livewire::test(CreateAnnouncement::class)
            ->fillForm([
                'type' => Announcement::TYPE_MODAL,
                'title' => 'T',
                'message' => 'Hi',
                'trigger_scroll' => $value,
                'status' => Announcement::STATUS_DRAFT,
            ])
            ->call('create')
            ->assertHasFormErrors(['trigger_scroll']);

        $this->assertSame(0, Announcement::query()->count());
    }

    /** @return array<string, array{0: int}> */
    public static function badScrolls(): array
    {
        return ['too high' => [101], 'negative' => [-1]];
    }

    public function test_saving_the_current_locale_keeps_other_locale_translations(): void
    {
        $this->actingAsSuperAdmin();
        $announcement = Announcement::factory()->create([
            'type' => Announcement::TYPE_MODAL,
            'title' => ['nl' => 'Nederlandse titel', 'fr' => 'Titre français'],
            'message' => ['nl' => 'Nederlands', 'fr' => 'Français'],
            'cta_label' => ['nl' => 'Knop', 'fr' => 'Bouton'],
            'cta_url' => '/contact/',
        ]);

        app()->setLocale('nl');

        Livewire::test(EditAnnouncement::class, ['record' => $announcement->getKey()])
            ->assertFormSet(['title' => 'Nederlandse titel', 'cta_label' => 'Knop'])
            ->fillForm(['title' => 'Nieuwe titel', 'cta_label' => 'Nieuwe knop', 'message' => 'Nieuw'])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $announcement->fresh();
        $this->assertSame('Nieuwe titel', $fresh->getTranslation('title', 'nl'));
        $this->assertSame('Nieuwe knop', $fresh->getTranslation('cta_label', 'nl'));
        $this->assertSame('Titre français', $fresh->getTranslation('title', 'fr'));
        $this->assertSame('Bouton', $fresh->getTranslation('cta_label', 'fr'));
        $this->assertSame('Français', $fresh->getTranslation('message', 'fr'));
    }

    public function test_announcement_lang_keys_are_identical_across_locales(): void
    {
        $keys = fn (string $locale): array => array_keys(Arr::dot(trans('website.announcements', [], $locale)));
        $en = $keys('en');
        $this->assertNotEmpty($en);

        foreach (['nl', 'fr', 'de'] as $locale) {
            $this->assertEqualsCanonicalizing($en, $keys($locale), "website.announcements keys differ for {$locale}");
        }
    }

    private function actingAsSuperAdmin(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');

        $this->actingAs($user);
    }
}
