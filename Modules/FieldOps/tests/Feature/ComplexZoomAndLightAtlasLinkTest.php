<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\EditComplex;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ViewComplex;
use Modules\FieldOps\Models\Complex;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 022 D2 (CLA-936, S17 + S18(4)) — the zoom of a complex is the one of the map
 * when the pin is placed or moved (no number field), and the site pages offer
 * «Open in LightAtlas» built from `fieldops.lightatlas_url`.
 */
class ComplexZoomAndLightAtlasLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** @return array{0: string, 1: string, 2: string} raw lat, lng, zoom */
    private function stored(Complex $complex): array
    {
        $row = DB::table('fo_complexes')->where('id', $complex->id)->first();

        return [$row->lat, $row->lng, $row->zoom];
    }

    /** @return array<string, array{0: class-string}> */
    public static function pages(): array
    {
        return [
            'view page' => [ViewComplex::class],
            'edit page' => [EditComplex::class],
        ];
    }

    // ---- Zoom: the map writes it, the form has no number input ----

    public function test_the_edit_form_has_no_zoom_number_input_only_a_hidden_field_the_map_writes(): void
    {
        $complex = Complex::factory()->create(['lat' => 50.9, 'lng' => 5.3, 'zoom' => 17]);

        $page = Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->assertFormFieldExists('zoom', fn ($field): bool => $field instanceof \Filament\Forms\Components\Hidden)
            ->assertSeeHtml('id="form.zoom"')
            ->assertSeeHtml('zoomInputId');

        $html = $page->html();
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*type="number"[^>]*form\.zoom|<input[^>]*form\.zoom[^>]*type="number"/', $html);

        foreach (['en', 'nl', 'fr', 'de'] as $locale) {
            $this->assertSame('fieldops::resource.complexes.fields.zoom', trans('fieldops::resource.complexes.fields.zoom', [], $locale));
        }
    }

    public function test_moving_the_pin_saves_the_zoom_of_the_map(): void
    {
        $complex = Complex::factory()->create(['lat' => 50.9, 'lng' => 5.3, 'zoom' => 17, 'location_confirmed_at' => null]);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.9001)
            ->set('data.lng', 5.3)
            ->set('data.zoom', 19)
            ->call('save')
            ->assertHasNoFormErrors();

        $complex->refresh();
        $this->assertEquals(19, $complex->zoom);
        $this->assertEquals(50.9001, $complex->lat);
        $this->assertNotNull($complex->location_confirmed_at);
    }

    public function test_placing_a_first_pin_saves_the_zoom_of_the_map(): void
    {
        $complex = Complex::factory()->create(['lat' => null, 'lng' => null, 'zoom' => 17, 'location_confirmed_at' => null]);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.9123)
            ->set('data.lng', 5.3456)
            ->set('data.zoom', 15)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(15, $complex->refresh()->zoom);
    }

    public function test_saving_without_moving_the_pin_keeps_the_stored_zoom(): void
    {
        $complex = Complex::factory()->create([
            'lat' => 50.1234567,
            'lng' => 5.7654321,
            'zoom' => 16.5,
            'location_confirmed_at' => null,
        ]);
        [$lat, $lng, $zoom] = $this->stored($complex);

        // The picker rewrites the pin (6 decimals) on load; it must not write the zoom there.
        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.123457)
            ->set('data.lng', 5.765432)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$lat, $lng, $zoom], $this->stored($complex));
        $this->assertNull($complex->refresh()->location_confirmed_at);
    }

    public function test_a_zoom_sent_without_a_moved_pin_is_ignored(): void
    {
        $complex = Complex::factory()->create(['lat' => 50.1234567, 'lng' => 5.7654321, 'zoom' => 16.5]);
        [, , $zoom] = $this->stored($complex);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.123457)
            ->set('data.lng', 5.765432)
            ->set('data.zoom', 12)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($zoom, $this->stored($complex)[2]);
    }

    public function test_a_complex_without_a_placed_pin_keeps_its_zoom(): void
    {
        $complex = Complex::factory()->create(['lat' => null, 'lng' => null, 'zoom' => 16.5, 'location_confirmed_at' => null]);
        [, , $zoom] = $this->stored($complex);

        // Untouched default centre plus a stray zoom: no pin was placed.
        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', (float) config('fieldops.default_map.lat'))
            ->set('data.lng', (float) config('fieldops.default_map.lng'))
            ->set('data.zoom', 12)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([null, null, $zoom], $this->stored($complex));
    }

    public function test_a_moved_pin_without_a_usable_zoom_keeps_the_stored_zoom(): void
    {
        $complex = Complex::factory()->create(['lat' => 50.9, 'lng' => 5.3, 'zoom' => 16.5]);
        [, , $zoom] = $this->stored($complex);

        foreach ([null, '', 'abc', 0, 99] as $bad) {
            Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
                ->set('data.lat', 50.9001)
                ->set('data.lng', 5.3)
                ->set('data.zoom', $bad)
                ->call('save')
                ->assertHasNoFormErrors();

            $this->assertSame($zoom, $this->stored($complex)[2], 'zoom kept for '.var_export($bad, true));

            $complex->forceFill(['lat' => 50.9, 'lng' => 5.3])->saveQuietly();
        }
    }

    // ---- Open in LightAtlas ----

    public function test_the_action_url_is_the_configured_base_plus_the_site_route(): void
    {
        config(['fieldops.lightatlas_url' => 'https://lightatlas.example.test', 'fieldops.field_app_url' => 'https://other.example.test']);
        $complex = Complex::factory()->create();

        foreach ([ViewComplex::class, EditComplex::class] as $page) {
            Livewire::test($page, ['record' => $complex->getRouteKey()])
                ->assertActionVisible('openInLightAtlas')
                ->assertActionHasUrl('openInLightAtlas', "https://lightatlas.example.test/map/sites/{$complex->id}")
                ->assertActionShouldOpenUrlInNewTab('openInLightAtlas');
        }
    }

    /** @return array<string, array{0: string}> */
    public static function trailingSlashes(): array
    {
        return [
            'no slash' => ['https://lightatlas.example.test'],
            'one slash' => ['https://lightatlas.example.test/'],
            'several slashes' => ['https://lightatlas.example.test///'],
            'padded' => ['  https://lightatlas.example.test/ '],
        ];
    }

    #[DataProvider('trailingSlashes')]
    public function test_a_trailing_slash_in_the_base_does_not_double_up(string $base): void
    {
        config(['fieldops.lightatlas_url' => $base]);
        $complex = Complex::factory()->create();

        Livewire::test(ViewComplex::class, ['record' => $complex->getRouteKey()])
            ->assertActionHasUrl('openInLightAtlas', "https://lightatlas.example.test/map/sites/{$complex->id}");
    }

    /** @return array<string, array{0: mixed}> */
    public static function unsetValues(): array
    {
        return ['null' => [null], 'empty' => [''], 'blank' => ['   '], 'slashes only' => ['/']];
    }

    #[DataProvider('unsetValues')]
    public function test_it_falls_back_to_the_field_app_url_when_lightatlas_url_is_not_set(mixed $unset): void
    {
        config(['fieldops.lightatlas_url' => $unset, 'fieldops.field_app_url' => 'https://field.example.test/']);
        $complex = Complex::factory()->create();

        foreach ([ViewComplex::class, EditComplex::class] as $page) {
            Livewire::test($page, ['record' => $complex->getRouteKey()])
                ->assertActionVisible('openInLightAtlas')
                ->assertActionHasUrl('openInLightAtlas', "https://field.example.test/map/sites/{$complex->id}");
        }
    }

    #[DataProvider('pages')]
    public function test_the_action_is_hidden_when_no_base_is_configured(string $page): void
    {
        config(['fieldops.lightatlas_url' => null, 'fieldops.field_app_url' => '']);
        $complex = Complex::factory()->create();

        Livewire::test($page, ['record' => $complex->getRouteKey()])
            ->assertActionHidden('openInLightAtlas');
    }

    public function test_the_config_key_reads_the_env_variable_and_is_documented(): void
    {
        $config = require base_path('Modules/FieldOps/Config/config.php');
        $this->assertArrayHasKey('lightatlas_url', $config);

        $readiness = (string) file_get_contents(base_path('docs/ai/production-readiness.md'));
        $this->assertStringContainsString('LIGHTATLAS_URL', $readiness);
        $this->assertStringContainsString('reload-config.sh', $readiness);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function labels(): array
    {
        return [
            'en' => ['en', 'Open in LightAtlas'],
            'nl' => ['nl', 'Openen in LightAtlas'],
            'fr' => ['fr', 'Ouvrir dans LightAtlas'],
            'de' => ['de', 'In LightAtlas öffnen'],
        ];
    }

    #[DataProvider('labels')]
    public function test_the_action_label_exists_in_every_locale(string $locale, string $label): void
    {
        $this->assertSame($label, trans('fieldops::resource.complexes.actions.open_in_lightatlas', [], $locale));

        config(['fieldops.lightatlas_url' => 'https://lightatlas.example.test']);
        app()->setLocale($locale);
        $complex = Complex::factory()->create();

        Livewire::test(ViewComplex::class, ['record' => $complex->getRouteKey()])
            ->assertActionHasLabel('openInLightAtlas', $label);
    }
}
