<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\EditComplex;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ViewComplex;
use Modules\FieldOps\Models\Complex;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 022 F2 (025 adjustment 1) — explicit «Confirm location» action on the complex
 * view and edit pages: confirms the stored point without moving it.
 */
class ComplexConfirmLocationActionTest extends TestCase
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

    /** @return array<string, array{0: class-string}> */
    public static function pages(): array
    {
        return [
            'view page' => [ViewComplex::class],
            'edit page' => [EditComplex::class],
        ];
    }

    /** @return array{0: ?string, 1: ?string, 2: mixed, 3: mixed} raw lat, lng, location_confirmed_at, version */
    private function stored(Complex $complex): array
    {
        $row = DB::table('fo_complexes')->where('id', $complex->id)->first();

        return [$row->lat, $row->lng, $row->location_confirmed_at, $row->version];
    }

    #[DataProvider('pages')]
    public function test_the_action_confirms_the_location_without_changing_coordinates(string $page): void
    {
        $complex = Complex::factory()->create([
            'lat' => 50.8292083,
            'lng' => 4.7488961,
            'location_confirmed_at' => null,
        ]);
        [$lat, $lng, , $version] = $this->stored($complex);

        Livewire::test($page, ['record' => $complex->getRouteKey()])
            ->assertActionVisible('confirmLocation')
            ->callAction('confirmLocation')
            ->assertHasNoActionErrors()
            ->assertNotified(__('fieldops::resource.complexes.notifications.location_confirmed'))
            ->assertActionHidden('confirmLocation');

        $stored = $this->stored($complex);
        $this->assertSame([$lat, $lng], [$stored[0], $stored[1]]);
        $this->assertNotNull($stored[2]);
        $this->assertSame((int) $version + 1, (int) $stored[3]);
        $this->assertNotNull($complex->refresh()->location_confirmed_at);
    }

    #[DataProvider('pages')]
    public function test_the_action_is_hidden_when_the_location_is_already_confirmed(string $page): void
    {
        $complex = Complex::factory()->create([
            'lat' => 50.8292083,
            'lng' => 4.7488961,
            'location_confirmed_at' => now()->subDay(),
        ]);

        Livewire::test($page, ['record' => $complex->getRouteKey()])
            ->assertActionHidden('confirmLocation');
    }

    #[DataProvider('pages')]
    public function test_the_action_is_hidden_when_the_complex_has_no_coordinates(string $page): void
    {
        $complex = Complex::factory()->create([
            'lat' => null,
            'lng' => null,
            'location_confirmed_at' => null,
        ]);

        Livewire::test($page, ['record' => $complex->getRouteKey()])
            ->assertActionHidden('confirmLocation');

        $this->assertSame([null, null, null], array_slice($this->stored($complex), 0, 3));
    }

    #[DataProvider('pages')]
    public function test_an_admin_can_confirm_too(string $page): void
    {
        // Same grants as RolesAndPermissionsSeeder gives the admin role.
        Role::findOrCreate('admin', 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update', 'fieldops.delete-infrastructure', 'fieldops.media', 'fieldops.ai']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $complex = Complex::factory()->create([
            'lat' => 50.1234567,
            'lng' => 5.7654321,
            'location_confirmed_at' => null,
        ]);

        Livewire::test($page, ['record' => $complex->getRouteKey()])
            ->callAction('confirmLocation')
            ->assertHasNoActionErrors();

        $this->assertNotNull($complex->refresh()->location_confirmed_at);
    }

    #[DataProvider('pages')]
    public function test_a_technician_cannot_reach_or_run_the_action(string $page): void
    {
        Role::findOrCreate('technician', 'web')->syncPermissions(['fieldops.create', 'fieldops.update']);
        $technician = User::factory()->create();
        $technician->assignRole('technician');
        $this->actingAs($technician);

        $complex = Complex::factory()->create([
            'lat' => 50.1234567,
            'lng' => 5.7654321,
            'location_confirmed_at' => null,
        ]);

        $this->assertFalse(ComplexResource::canAccess());
        Livewire::test($page, ['record' => $complex->getRouteKey()])->assertForbidden();

        $this->assertNull($this->stored($complex)[2]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function labels(): array
    {
        return [
            'en' => ['en', 'Confirm location'],
            'nl' => ['nl', 'Locatie bevestigen'],
            'fr' => ['fr', 'Confirmer la position'],
            'de' => ['de', 'Position bestätigen'],
        ];
    }

    #[DataProvider('labels')]
    public function test_the_action_label_exists_in_the_four_locales(string $locale, string $label): void
    {
        app()->setLocale($locale);

        $this->assertSame($label, __('fieldops::resource.complexes.actions.confirm_location'));
        $this->assertNotSame(
            'fieldops::resource.complexes.notifications.location_confirmed',
            __('fieldops::resource.complexes.notifications.location_confirmed'),
        );

        $complex = Complex::factory()->create([
            'lat' => 50.1234567,
            'lng' => 5.7654321,
            'location_confirmed_at' => null,
        ]);

        Livewire::test(ViewComplex::class, ['record' => $complex->getRouteKey()])
            ->assertSee($label);
    }
}
