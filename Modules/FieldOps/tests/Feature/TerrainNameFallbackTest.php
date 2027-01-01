<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Terrains\Pages\ViewTerrain;
use Modules\FieldOps\Filament\Resources\TerrainResource;
use Modules\FieldOps\Filament\Support\FieldOpsBreadcrumbs;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationResult;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-904 (022 F4): a terrain created in one language only (the AI translation
 * has not arrived) must keep its name in every other language — in the
 * back-office and in the API — instead of showing "#id", blank, or null.
 */
class TerrainNameFallbackTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'QA Terrein 1';

    protected function setUp(): void
    {
        parent::setUp();
        // Queue::fake: the AI translation job must NOT run, so the terrain keeps
        // only its `en` text — exactly the production case.
        Queue::fake();
        Notification::fake();
        config(['filesystems.disks.local.root' => sys_get_temp_dir().'/cla904-media-'.Str::uuid()]);
        foreach (['super_admin', 'admin', 'client'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->byDefault()
            ->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        $this->mock(TextGenerationManager::class, fn ($m) => $m->shouldReceive('generate')->byDefault()
            ->andReturn(new TextGenerationResult(text: '{}', json: null, provider: 'gemini', model: 'gemini-2.5-flash', inputTokens: null, outputTokens: null, durationMs: 0)));
    }

    /** @return array<string, array{string}> */
    public static function otherLocales(): array
    {
        return ['fr' => ['fr'], 'nl' => ['nl']];
    }

    private function enOnlyTerrain(?Complex $complex = null, array $extra = []): Terrain
    {
        $complex ??= Complex::factory()->create();

        return Terrain::factory()->create(array_merge([
            'complex_id' => $complex->id,
            'name' => ['en' => self::NAME],
            'lat' => 51.164145,
            'lng' => 5.163746,
        ], $extra));
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $user;
    }

    #[DataProvider('otherLocales')]
    public function test_view_terrain_header_title_and_breadcrumb_show_the_name_not_the_id(string $locale): void
    {
        $this->admin();
        $terrain = $this->enOnlyTerrain();
        app()->setLocale($locale);

        // Sanity: this is the production shape — nothing in the viewer's language.
        self::assertSame('', $terrain->getTranslation('name', $locale, false));

        $page = Livewire::test(ViewTerrain::class, ['record' => $terrain->getRouteKey()])
            ->assertOk()
            ->assertSeeHtml('<h1 class="fieldops-profile-hero__title">'.self::NAME.'</h1>')
            ->assertDontSeeHtml('<h1 class="fieldops-profile-hero__title">#'.$terrain->id.'</h1>');

        self::assertSame(self::NAME, (string) $page->instance()->getTitle());
        self::assertSame(self::NAME, (string) TerrainResource::getRecordTitle($terrain));

        $crumbs = array_values($page->instance()->getBreadcrumbs());
        self::assertContains(self::NAME, $crumbs);
        self::assertNotContains('#'.$terrain->id, $crumbs);
        self::assertSame(self::NAME, last(FieldOpsBreadcrumbs::terrainTrail($terrain)));
    }

    #[DataProvider('otherLocales')]
    public function test_complex_and_terrain_map_labels_and_terrain_table_show_the_name(string $locale): void
    {
        $this->admin();
        $complex = Complex::factory()->create();
        $terrain = $this->enOnlyTerrain($complex);
        app()->setLocale($locale);

        $complexMarkers = $this->mapState(ComplexResource::class, $complex->fresh())['markers'];
        self::assertContains(self::NAME, array_column($complexMarkers, 'label'));

        $terrainMarkers = $this->mapState(TerrainResource::class, $terrain->fresh())['markers'];
        self::assertContains(self::NAME, array_column($terrainMarkers, 'label'));

        // Terrain list (TerrainResource table column) and the complex's Terrains tab.
        Livewire::test(\Modules\FieldOps\Filament\Resources\Terrains\Pages\ListTerrains::class)
            ->assertSee(self::NAME);
        Livewire::test(\Modules\FieldOps\Filament\Resources\Complexes\RelationManagers\TerrainsRelationManager::class, [
            'ownerRecord' => $complex,
            'pageClass' => \Modules\FieldOps\Filament\Resources\Complexes\Pages\ViewComplex::class,
        ])->assertSee(self::NAME);
    }

    #[DataProvider('otherLocales')]
    public function test_work_order_api_equipment_label_is_the_name_not_terrain_hash_id(string $locale): void
    {
        $a = $this->topology();
        $token = $this->backofficeToken();

        $created = $this->withToken($token)
            ->withHeader('Accept-Language', $locale)
            ->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/maintenance-work-orders", $this->orderPayload())
            ->assertCreated()
            ->assertJsonPath('data.equipment.label', self::NAME);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->withHeader('Accept-Language', $locale)
            ->getJson('/api/v1/fieldops/maintenance-work-orders/'.$created->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.equipment.kind', 'terrain')
            ->assertJsonPath('data.equipment.label', self::NAME);
    }

    #[DataProvider('otherLocales')]
    public function test_client_portal_infrastructure_returns_the_terrain_name(string $locale): void
    {
        // Only a `de` text: the portal asks for the request locale, then the app
        // fallback (`nl`), and used to answer '' when neither had text.
        $a = $this->topology(['de' => self::NAME]);
        [, $token] = $this->clientUser($a['client']);

        $this->withToken($token)
            ->withHeader('Accept-Language', $locale)
            ->getJson('/api/v1/fieldops/client-portal/infrastructure')
            ->assertOk()
            ->assertJsonPath('data.0.terrains.0.id', $a['terrain']->id)
            ->assertJsonPath('data.0.terrains.0.name', self::NAME);
    }

    #[DataProvider('otherLocales')]
    public function test_request_snapshot_stores_the_terrain_name_not_null(string $locale): void
    {
        $a = $this->topology();
        [, $token] = $this->clientUser($a['client']);

        $this->withToken($token)
            ->withHeader('Accept-Language', $locale)
            ->postJson('/api/v1/fieldops/maintenance-requests', [
                'maintainable_type' => 'terrain',
                'maintainable_id' => $a['terrain']->id,
                'category' => 'physical_damage',
                'impact' => 'medium',
                'description' => 'The installation is not operating correctly.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.installation_snapshot.kind', 'terrain')
            ->assertJsonPath('data.installation_snapshot.name', self::NAME);
    }

    /**
     * PRESERVE: a terrain that HAS text in the current locale keeps showing that
     * locale's text everywhere — the fallback only fills blanks.
     */
    public function test_a_terrain_with_the_current_locale_still_shows_that_locales_text(): void
    {
        $this->admin();
        $a = $this->topology(['en' => self::NAME, 'fr' => 'Terrain de QA', 'nl' => 'QA Veld']);
        app()->setLocale('fr');

        $page = Livewire::test(ViewTerrain::class, ['record' => $a['terrain']->getRouteKey()])
            ->assertSeeHtml('<h1 class="fieldops-profile-hero__title">Terrain de QA</h1>');
        self::assertSame('Terrain de QA', (string) $page->instance()->getTitle());
        self::assertSame('Terrain de QA', last(FieldOpsBreadcrumbs::terrainTrail($a['terrain'])));

        $labels = array_column($this->mapState(TerrainResource::class, $a['terrain']->fresh())['markers'], 'label');
        self::assertContains('Terrain de QA', $labels);

        $token = $this->backofficeToken();
        $this->withToken($token)->withHeader('Accept-Language', 'fr')
            ->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/maintenance-work-orders", $this->orderPayload())
            ->assertCreated()
            ->assertJsonPath('data.equipment.label', 'Terrain de QA');

        [, $clientToken] = $this->clientUser($a['client']);
        // Client portal: since CLA-918 it follows Accept-Language, so a terrain
        // with text in the requested locale keeps that text.
        $this->app['auth']->forgetGuards();
        $this->withToken($clientToken)->withHeader('Accept-Language', 'fr')
            ->getJson('/api/v1/fieldops/client-portal/infrastructure')
            ->assertOk()
            ->assertJsonPath('data.0.terrains.0.name', 'Terrain de QA');
    }

    /**
     * PRESERVE: when no language has text at all, the pre-existing "#id" / generic
     * labels still apply (the helper returns null; callers keep their last resort).
     */
    public function test_a_terrain_without_any_name_keeps_the_id_last_resort(): void
    {
        $this->admin();
        $a = $this->topology([]);
        app()->setLocale('fr');

        $labels = array_column($this->mapState(TerrainResource::class, $a['terrain']->fresh())['markers'], 'label');
        self::assertContains('#'.$a['terrain']->id, $labels);

        $this->withToken($this->backofficeToken())->withHeader('Accept-Language', 'fr')
            ->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/maintenance-work-orders", $this->orderPayload())
            ->assertCreated()
            ->assertJsonPath('data.equipment.label', __('fieldops::resource.terrains.model_label').' #'.$a['terrain']->id);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function mapState(string $resource, $record): array
    {
        $method = new ReflectionMethod($resource, 'buildMapPanelState');

        return $method->invoke(null, $record);
    }

    private function topology(array $name = ['en' => self::NAME]): array
    {
        $client = FoClient::factory()->create(['name' => 'Client A']);
        $complex = Complex::factory()->create(['client_id' => $client->id, 'name' => 'Client A site']);
        $terrain = Terrain::factory()->create([
            'complex_id' => $complex->id,
            'terrain_type_id' => TerrainType::factory()->create(['code' => 'soccer'])->id,
            'name' => $name,
            'lat' => 51.3,
            'lng' => 4.4,
        ]);

        return compact('client', 'complex', 'terrain');
    }

    private function backofficeToken(): string
    {
        $user = UserFactory::new()->create();
        $user->assignRole('admin');
        $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        $this->app['auth']->forgetGuards();

        return $user->createToken('cla904')->plainTextToken;
    }

    private function clientUser(FoClient $client): array
    {
        $user = UserFactory::new()->create();
        $user->assignRole('client');
        $user->fieldOpsClients()->attach($client->id, [
            'is_active' => true,
            'can_view' => true,
            'can_report' => true,
            'can_manage_contacts' => false,
        ]);
        $this->app['auth']->forgetGuards();

        return [$user, $user->createToken('cla904')->plainTextToken];
    }

    private function orderPayload(): array
    {
        $type = FoMaintenanceType::query()->where('code', 'corrective')->first()
            ?? FoMaintenanceType::factory()->corrective()->create();

        return [
            'fo_maintenance_type_id' => $type->id,
            'scheduled_for' => '2026-07-24 08:00:00',
            'priority' => 'high',
            'problem_description' => 'Inspection needed',
        ];
    }
}
