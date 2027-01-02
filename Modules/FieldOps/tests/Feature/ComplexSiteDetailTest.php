<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\EditComplex;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 022 part D, slice D1 (CLA-936): the site page. The name, client and address come from the ERP and are
 * read-only text on the view and edit pages; saving the edit never changes them; the summary counts fields,
 * poles, luminaires, electrical boards and open requests; the «zoom» chip is gone.
 */
class ComplexSiteDetailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function site(array $attributes = []): Complex
    {
        return Complex::factory()->create(array_merge([
            'name' => 'Terreinen',
            'client_id' => FoClient::factory()->create(['name' => 'Bocholt VV'])->id,
            'street' => 'Koutermanstraat 2',
            'zipcode' => 'BE3570',
            'city' => 'Alken',
            'lat' => 50.875535,
            'lng' => 5.311814,
            'zoom' => 16,
        ], $attributes));
    }

    /** @return array<string, mixed> the stored name, client and address, straight from the table */
    private function erpValues(Complex $complex): array
    {
        return (array) DB::table('fo_complexes')
            ->where('id', $complex->id)
            ->first(['name', 'client_id', 'street', 'zipcode', 'city']);
    }

    /** The «From the ERP» block of a page, as plain text (and whether it holds an input). */
    private function erpBlock(string $html): array
    {
        $this->assertSame(1, preg_match('#<section[^>]*data-fieldops-erp-block.*?</section>#s', $html, $match), 'The «From the ERP» block is missing.');

        return [
            trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($match[0]), ENT_QUOTES))),
            str_contains($match[0], '<input') || str_contains($match[0], '<select') || str_contains($match[0], '<textarea'),
        ];
    }

    // ------------------------------------------------- the edit never changes the ERP data

    public function test_saving_another_zoom_with_a_moved_pin_never_changes_name_client_or_address(): void
    {
        $complex = $this->site();
        $before = $this->erpValues($complex);

        // CLA-936: the zoom is saved only together with a moved pin.
        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.9123)
            ->set('data.lng', 5.3456)
            ->set('data.zoom', 18)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(18, $complex->refresh()->zoom);
        $this->assertSame($before, $this->erpValues($complex));
    }

    public function test_saving_other_coordinates_never_changes_name_client_or_address(): void
    {
        $complex = $this->site();
        $before = $this->erpValues($complex);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.9123)
            ->set('data.lng', 5.3456)
            ->call('save')
            ->assertHasNoFormErrors();

        $complex->refresh();
        $this->assertEquals(50.9123, $complex->lat);
        $this->assertNotNull($complex->location_confirmed_at);
        $this->assertSame($before, $this->erpValues($complex));
    }

    public function test_values_sent_for_the_erp_fields_are_ignored_on_save(): void
    {
        $complex = $this->site();
        $before = $this->erpValues($complex);
        $otherClient = FoClient::factory()->create();

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.name', 'Renamed by hand')
            ->set('data.client_id', $otherClient->id)
            ->set('data.street', 'Elsewhere 1')
            ->set('data.city', 'Nowhere')
            ->set('data.zipcode', 'XX0000')
            ->set('data.lat', 50.9123)
            ->set('data.lng', 5.3456)
            ->set('data.zoom', 18)
            ->call('save');

        $this->assertEquals(18, $complex->refresh()->zoom);
        $this->assertSame($before, $this->erpValues($complex));
    }

    public function test_the_form_has_no_name_client_or_address_input_but_keeps_the_zoom(): void
    {
        $complex = $this->site();

        $page = Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()]);

        foreach (['name', 'client_id', 'street', 'city', 'zipcode'] as $field) {
            $page->assertFormFieldDoesNotExist($field);
        }
        // CLA-936: the zoom is a hidden field the map writes, not an input.
        $page->assertFormFieldExists('zoom', fn ($field): bool => $field instanceof \Filament\Forms\Components\Hidden);
    }

    // ------------------------------------------------------------------- the ERP block

    /** @return array<string, array{0: string, 1: string, 2: string}> locale, heading, sentence */
    public static function erpTexts(): array
    {
        return [
            'en' => ['en', 'From the ERP', 'Changed in the ERP. The nightly update brings it here.'],
            'nl' => ['nl', 'Uit het ERP', 'Gewijzigd in het ERP. De nachtelijke update brengt het hier.'],
            'fr' => ['fr', 'Depuis l\'ERP', 'Modifié dans l\'ERP. La mise à jour nocturne le répercute ici.'],
            'de' => ['de', 'Aus dem ERP', 'Im ERP geändert. Die nächtliche Aktualisierung übernimmt es hier.'],
        ];
    }

    #[DataProvider('erpTexts')]
    public function test_the_view_page_shows_the_erp_block_as_plain_text(string $locale, string $heading, string $sentence): void
    {
        $complex = $this->site();

        $html = $this->withHeaders(['Accept-Language' => $locale])->get("/complexes/{$complex->id}")->assertOk()->getContent();
        [$text, $hasInput] = $this->erpBlock($html);

        $this->assertFalse($hasInput, 'The ERP values are text, not inputs.');
        $this->assertStringContainsString($heading, $text);
        $this->assertStringContainsString('Terreinen', $text);
        $this->assertStringContainsString('Bocholt VV', $text);
        $this->assertStringContainsString('Koutermanstraat 2, BE3570, Alken', $text);
        $this->assertStringContainsString($sentence, $text);
    }

    #[DataProvider('erpTexts')]
    public function test_the_edit_page_shows_the_erp_block_as_plain_text(string $locale, string $heading, string $sentence): void
    {
        $complex = $this->site();

        $html = $this->withHeaders(['Accept-Language' => $locale])->get("/complexes/{$complex->id}/edit")->assertOk()->getContent();
        [$text, $hasInput] = $this->erpBlock($html);

        $this->assertFalse($hasInput, 'The ERP values are text, not inputs.');
        $this->assertStringContainsString($heading, $text);
        $this->assertStringContainsString('Terreinen', $text);
        $this->assertStringContainsString('Bocholt VV', $text);
        $this->assertStringContainsString('Koutermanstraat 2, BE3570, Alken', $text);
        $this->assertStringContainsString($sentence, $text);
    }

    public function test_the_erp_block_of_a_site_without_client_or_address_shows_a_dash(): void
    {
        $complex = $this->site(['client_id' => null, 'street' => null, 'zipcode' => null, 'city' => null]);

        [$text] = $this->erpBlock($this->get("/complexes/{$complex->id}")->assertOk()->getContent());

        $this->assertStringContainsString('Terreinen', $text);
        $this->assertSame(2, substr_count($text, '—'), 'Client and address show a dash.');
    }

    // --------------------------------------------------------------------- the summary

    /** @return array<string, int> label => value of the summary pills of the view page */
    private function summary(Complex $complex): array
    {
        $html = $this->get("/complexes/{$complex->id}")->assertOk()->getContent();
        preg_match_all('#fieldops-map-panel__summary-value">(\d+)</span>\s*<span>([^<]+)</span>#', $html, $matches, PREG_SET_ORDER);

        $pills = [];
        foreach ($matches as $match) {
            $pills[html_entity_decode($match[2], ENT_QUOTES)] = (int) $match[1];
        }

        return $pills;
    }

    public function test_the_summary_counts_fields_poles_luminaires_boards_and_open_requests(): void
    {
        $complex = $this->site();
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $archived = Terrain::factory()->create(['complex_id' => $complex->id, 'archived_at' => now()]);
        Terrain::factory()->create(['complex_id' => $complex->id]);
        $structures = Structure::factory()->count(3)->create(['complex_id' => $complex->id]);
        $structures[0]->terrains()->attach($terrain);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structures[0]);
        $luminaires = Luminaire::factory()->count(2)->create(['luminaire_frame_id' => $frame->id]);
        // Linked to the site directly AND through a field: it counts once.
        $board = ElectricalBoard::factory()->create();
        $complex->electricalBoards()->attach($board);
        $board->terrains()->attach($terrain);
        $this->request($luminaires[0], MaintenanceRequestStatus::RECEIVED);
        $this->request($luminaires[1], MaintenanceRequestStatus::CLOSED);

        // An unrelated site with equipment must not leak into the counts.
        $other = $this->site();
        Terrain::factory()->create(['complex_id' => $other->id]);

        $this->assertSame([
            'Fields' => 2,
            'Poles' => 3,
            'Luminaires' => 2,
            'Electrical boards' => 1,
            'Open requests' => 1,
        ], $this->summary($complex));
    }

    public function test_the_summary_of_an_empty_site_shows_every_count_as_zero(): void
    {
        $this->assertSame([
            'Fields' => 0,
            'Poles' => 0,
            'Luminaires' => 0,
            'Electrical boards' => 0,
            'Open requests' => 0,
        ], $this->summary($this->site()));
    }

    public function test_the_summary_labels_are_translated(): void
    {
        $complex = $this->site();

        $html = $this->withHeaders(['Accept-Language' => 'nl'])->get("/complexes/{$complex->id}")->assertOk()->getContent();

        foreach (['Terreinen', 'Masten', 'Armaturen', 'Elektrische kasten', 'Openstaande meldingen'] as $label) {
            $this->assertStringContainsString('<span>'.$label.'</span>', $html);
        }
    }

    public function test_the_zoom_chip_is_gone_from_the_view(): void
    {
        $complex = $this->site(['zoom' => 16]);

        $this->get("/complexes/{$complex->id}")
            ->assertOk()
            ->assertDontSee('zoom 16')
            ->assertSee('Koutermanstraat 2, BE3570, Alken');
    }

    private function request(Luminaire $luminaire, MaintenanceRequestStatus $status): FoMaintenanceRequest
    {
        return FoMaintenanceRequest::query()->create([
            'client_id' => FoClient::factory()->create()->id,
            'reported_by_user_id' => $this->admin->id,
            'maintainable_type' => $luminaire::class,
            'maintainable_id' => $luminaire->id,
            'status' => $status,
            'category' => 'lamp_out',
            'impact' => 'partial',
            'description' => 'CLA-936',
        ]);
    }
}
