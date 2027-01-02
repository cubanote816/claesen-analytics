<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\EditComplex;
use Modules\FieldOps\Models\Complex;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 022 F2 — saving a complex in the back office confirms its location only
 * when the pin actually moved (same rule as the API update).
 */
class ComplexEditLocationConfirmTest extends TestCase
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

    /** @return array{0: ?string, 1: ?string, 2: mixed} raw lat, lng, location_confirmed_at */
    private function stored(Complex $complex): array
    {
        $row = DB::table('fo_complexes')->where('id', $complex->id)->first();

        return [$row->lat, $row->lng, $row->location_confirmed_at];
    }

    public function test_changing_another_field_keeps_the_location_unconfirmed_and_coordinates_unchanged(): void
    {
        $complex = Complex::factory()->create([
            'lat' => 50.1234567,
            'lng' => 5.7654321,
            'zoom' => 17,
            'location_confirmed_at' => null,
        ]);
        [$lat, $lng] = $this->stored($complex);

        // The picker re-writes the pin rounded to 6 decimals on every page load.
        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.123457)
            ->set('data.lng', 5.765432)
            ->set('data.zoom', 18)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(17, $complex->refresh()->zoom);
        $this->assertNull($complex->location_confirmed_at);
        $this->assertSame([$lat, $lng], array_slice($this->stored($complex), 0, 2));
    }

    public function test_picker_value_rounded_to_six_decimals_of_a_seven_decimal_coordinate_does_not_confirm(): void
    {
        $complex = Complex::factory()->create([
            'lat' => 50.8292083,
            'lng' => 4.7488961,
            'zoom' => 17,
            'location_confirmed_at' => null,
        ]);
        [$lat, $lng] = $this->stored($complex);
        $this->assertSame(['50.8292083', '4.7488961'], [$lat, $lng]);

        // Picker shows 6 decimals: 50.8292083 -> 50.829208, 4.7488961 -> 4.748896.
        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.829208)
            ->set('data.lng', 4.748896)
            ->set('data.zoom', 18)
            ->call('save')
            ->assertHasNoFormErrors();

        $complex->refresh();
        $this->assertEquals(17, $complex->zoom);
        $this->assertNull($complex->location_confirmed_at);
        $this->assertSame(['50.8292083', '4.7488961'], array_slice($this->stored($complex), 0, 2));
    }

    public function test_complex_without_coordinates_saved_with_default_centre_stays_null_and_unconfirmed(): void
    {
        $complex = Complex::factory()->create([
            'lat' => null,
            'lng' => null,
            'zoom' => 17,
            'location_confirmed_at' => null,
        ]);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 51.163500)
            ->set('data.lng', 5.164000)
            ->set('data.zoom', 18)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(17, $complex->refresh()->zoom);
        $this->assertSame([null, null, null], $this->stored($complex));
    }

    public function test_complex_without_coordinates_saved_untouched_stays_null_and_unconfirmed(): void
    {
        $complex = Complex::factory()->create([
            'lat' => null,
            'lng' => null,
            'location_confirmed_at' => null,
        ]);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([null, null, null], $this->stored($complex));
    }

    public function test_placing_a_pin_on_a_complex_without_coordinates_confirms_it(): void
    {
        $complex = Complex::factory()->create([
            'lat' => null,
            'lng' => null,
            'location_confirmed_at' => null,
        ]);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.912300)
            ->set('data.lng', 5.345600)
            ->call('save')
            ->assertHasNoFormErrors();

        $complex->refresh();
        $this->assertEquals(50.9123, $complex->lat);
        $this->assertEquals(5.3456, $complex->lng);
        $this->assertNotNull($complex->location_confirmed_at);
    }

    public function test_moving_the_pin_confirms_the_location(): void
    {
        $complex = Complex::factory()->create([
            'lat' => 50.9000000,
            'lng' => 5.3000000,
            'location_confirmed_at' => null,
        ]);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.900100)
            ->set('data.lng', 5.300000)
            ->call('save')
            ->assertHasNoFormErrors();

        $complex->refresh();
        $this->assertEquals(50.9001, $complex->lat);
        $this->assertNotNull($complex->location_confirmed_at);
    }

    public function test_a_confirmed_location_stays_confirmed_when_only_another_field_changes(): void
    {
        $confirmedAt = now()->subDays(3)->startOfSecond();
        $complex = Complex::factory()->create([
            'lat' => 50.1234567,
            'lng' => 5.7654321,
            'zoom' => 17,
            'location_confirmed_at' => $confirmedAt,
        ]);
        [$lat, $lng] = $this->stored($complex);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.123457)
            ->set('data.lng', 5.765432)
            ->set('data.zoom', 18)
            ->call('save')
            ->assertHasNoFormErrors();

        $complex->refresh();
        $this->assertEquals(17, $complex->zoom);
        $this->assertTrue($complex->location_confirmed_at->equalTo($confirmedAt));
        $this->assertSame([$lat, $lng], array_slice($this->stored($complex), 0, 2));
    }
}
