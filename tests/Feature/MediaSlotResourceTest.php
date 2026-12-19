<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\Resources\MediaSlotResource\Pages\CreateMediaSlot;
use App\Filament\Clusters\Website\Resources\MediaSlotResource\Pages\ListMediaSlots;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Website\Models\MediaSlot;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-853 T1: the suggested slots per site, and the media rule of the slot form.
 */
final class MediaSlotResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('public');
        Storage::fake('local');
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');
        $this->actingAs($user);
    }

    private function siteMedia(Site $site)
    {
        return $site->addMedia(UploadedFile::fake()->image('team.png', 400, 300))
            ->toMediaCollection('imagery');
    }

    public function test_claesen_suggests_its_own_slot_catalogue(): void
    {
        $expected = [
            'home.hero',
            'home.sector.sport',
            'home.sector.stadion',
            'home.sector.industrie',
            'home.sector.publiek',
            'over-ons.team',
            'home.method.studie',
            'home.method.grond',
            'home.method.mast',
            'home.method.install',
            'home.method.meting',
            ...array_map(fn (int $n): string => "home.client.{$n}", range(1, 11)),
            'seo.og-default',
        ];

        $this->assertSame($expected, MediaSlot::suggestedFor('claesen-verlichting'));
    }

    public function test_electro_bertels_suggestions_are_unchanged(): void
    {
        $this->assertSame([
            'home.hero',
            'bedrijven.hero',
            'projectcase.hero',
            'winkel.photo',
            'over-ons.team',
            'over-ons.cert-1',
            'over-ons.cert-2',
            'over-ons.cert-3',
            'over-ons.cert-4',
            'home.featured-diagram',
            'home.shop-photo',
        ], MediaSlot::suggestedFor('electro-bertels'));
    }

    public function test_an_unknown_site_suggests_nothing(): void
    {
        $this->assertSame([], MediaSlot::suggestedFor('nope'));
    }

    public function test_every_suggested_claesen_slot_has_a_label_in_every_locale(): void
    {
        foreach (['nl', 'en', 'fr', 'de'] as $locale) {
            foreach (MediaSlot::suggestedFor('claesen-verlichting') as $slot) {
                $label = MediaSlot::labelFor($slot, $locale);
                $this->assertNotSame($slot, $label, "{$locale}: {$slot} has no label");
            }
        }
    }

    public function test_a_site_media_item_can_be_chosen_for_a_slot(): void
    {
        $media = $this->siteMedia(Site::findOrFail(Site::claesenId()));

        Livewire::test(CreateMediaSlot::class)
            ->fillForm(['slot' => 'home.hero', 'media_id' => $media->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('website_media_slots', [
            'site_id' => Site::claesenId(),
            'slot' => 'home.hero',
            'media_id' => $media->id,
        ]);
    }

    public function test_media_of_another_site_is_rejected(): void
    {
        $other = Site::factory()->create([
            'organization_id' => Organization::query()->value('id'),
        ]);
        $media = $this->siteMedia($other);

        Livewire::test(CreateMediaSlot::class)
            ->fillForm(['slot' => 'home.hero', 'media_id' => $media->id])
            ->call('create')
            ->assertHasFormErrors(['media_id']);

        $this->assertSame(0, MediaSlot::query()->count());
    }

    public function test_the_slot_field_is_free_text_with_the_claesen_suggestions_as_datalist(): void
    {
        $field = Livewire::test(CreateMediaSlot::class)
            ->instance()->getSchema('form')->getComponent('slot');

        $this->assertInstanceOf(TextInput::class, $field);
        $this->assertSame(MediaSlot::CLAESEN_SUGGESTED_SLOTS, array_values($field->getDatalistOptions()));
    }

    public function test_a_bertels_editor_can_save_a_custom_slot_key(): void
    {
        $organization = Organization::factory()->create(['slug' => 'electro-bertels']);
        $site = Site::factory()->create(['organization_id' => $organization->id, 'key' => 'electro-bertels']);
        $media = $this->siteMedia($site);

        Filament::setCurrentPanel('bertels');

        $component = Livewire::test(CreateMediaSlot::class);
        $this->assertSame(
            MediaSlot::SUGGESTED_SLOTS,
            array_values($component->instance()->getSchema('form')->getComponent('slot')->getDatalistOptions()),
        );

        $component->fillForm(['slot' => 'custom.my-key', 'media_id' => $media->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('website_media_slots', ['site_id' => $site->id, 'slot' => 'custom.my-key']);
    }

    /** The list shows what a Claesen slot changes on the site under its key; a custom key shows no label. */
    public function test_the_list_shows_the_slot_label_under_its_key(): void
    {
        $media = $this->siteMedia(Site::findOrFail(Site::claesenId()));
        MediaSlot::query()->create(['site_id' => Site::claesenId(), 'slot' => 'home.hero', 'media_id' => $media->id]);
        MediaSlot::query()->create(['site_id' => Site::claesenId(), 'slot' => 'custom.banner', 'media_id' => $media->id]);

        Livewire::test(ListMediaSlots::class)
            ->assertSee('home.hero')
            ->assertSee(MediaSlot::labelFor('home.hero'))
            ->assertSee('custom.banner');
        $this->assertNotSame('home.hero', MediaSlot::labelFor('home.hero'));
        $this->assertSame('custom.banner', MediaSlot::labelFor('custom.banner'));
    }
}
