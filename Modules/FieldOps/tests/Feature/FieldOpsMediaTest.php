<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FieldOpsMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
    }

    // CLA-369 tightened FieldOps tenant scoping to single-record access (not just
    // lists) — this helper stands in for "generic authenticated internal staff"
    // across the whole file, none of these tests exercise tenant scope itself, so
    // it needs fieldops.view-all-clients like CLA-369 already gave
    // MaintenanceWorkOrderTest/MaintenanceRequestTest/MaintenanceWorkOrderAuditNotificationTest.
    // CLA-498: also grants fieldops.media — store() now checks it via
    // FieldOpsInfrastructurePolicy::media(), same treatment CLA-378/497 already gave
    // the equivalent helpers elsewhere when a new permission started being enforced.
    private function user(): array
    {
        $user = UserFactory::new()->create();
        $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        $user->givePermissionTo(Permission::findOrCreate('fieldops.media', 'web'));
        $token = $user->createToken('test')->plainTextToken;

        return [$user, $token];
    }

    /**
     * UploadedFile::fake()->create() generates dummy bytes, not real PDF content —
     * Media Library's acceptsMimeTypes() sniffs actual content, so a fake "PDF"
     * gets detected as application/x-empty and rejected. Build a real minimal PDF.
     */
    private function fakePdf(string $name = 'plan.pdf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, "%PDF-1.4\n%%EOF");

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    // ── store: one full round-trip per model type ───────────────────────────────

    public function test_store_uploads_photo_to_complex(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();

        $response = $this->withToken($token)->postJson("/api/v1/fieldops/complexes/{$complex->id}/media", [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ]);

        $response->assertStatus(201)->assertJsonPath('success', true);
        $this->assertCount(1, $complex->fresh()->getMedia('photos'));
    }

    // CLA-503: url()/thumb_url() used to build absolute URLs from this server's
    // own internal Host (the tunnel's backoffice.claesen.local), never the
    // client's real public domain. Relative now — the frontend resolver
    // (Claesen-Sport's resolveApiAssetUrl(), Claesen-Client's
    // resolveAttachmentUrl()) prepends the correct origin at read time.
    public function test_store_response_and_persisted_payload_use_relative_urls(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();

        $response = $this->withToken($token)->postJson("/api/v1/fieldops/complexes/{$complex->id}/media", [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ]);

        $url = $response->json('data.url');
        $this->assertSame("/api/v1/fieldops/media/{$response->json('data.id')}", $url);
        $this->assertStringStartsNotWith('http', $url);

        $payload = $this->withToken($token)
            ->getJson("/api/v1/fieldops/complexes/{$complex->id}")
            ->json('data.photos.0');
        $this->assertStringStartsNotWith('http', $payload['url']);
    }

    public function test_store_uploads_photo_to_terrain(): void
    {
        [, $token] = $this->user();
        $terrain = Terrain::factory()->create();

        $response = $this->withToken($token)->postJson("/api/v1/fieldops/terrains/{$terrain->id}/media", [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ]);

        $response->assertStatus(201);
        $this->assertCount(1, $terrain->fresh()->getMedia('photos'));
    }

    public function test_store_uploads_document_to_structure(): void
    {
        [, $token] = $this->user();
        $structure = Structure::factory()->create();

        $response = $this->withToken($token)->postJson("/api/v1/fieldops/structures/{$structure->id}/media", [
            'collection' => 'documents',
            'file'       => $this->fakePdf(),
        ]);

        $response->assertStatus(201);
        $this->assertCount(1, $structure->fresh()->getMedia('documents'));
    }

    public function test_store_uploads_photo_to_electrical_board(): void
    {
        [, $token] = $this->user();
        $board = ElectricalBoard::factory()->create();

        $response = $this->withToken($token)->postJson("/api/v1/fieldops/electrical-boards/{$board->id}/media", [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ]);

        $response->assertStatus(201);
        $this->assertCount(1, $board->fresh()->getMedia('photos'));
    }

    // ── validation ────────────────────────────────────────────────────────────

    public function test_store_requires_collection(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();

        $this->withToken($token)->postJson("/api/v1/fieldops/complexes/{$complex->id}/media", [
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertStatus(422)->assertJsonValidationErrors('collection');
    }

    public function test_store_rejects_invalid_collection(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();

        $this->withToken($token)->postJson("/api/v1/fieldops/complexes/{$complex->id}/media", [
            'collection' => 'invalid',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ])->assertStatus(422)->assertJsonValidationErrors('collection');
    }

    public function test_store_rejects_pdf_in_photos_collection(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();

        $this->withToken($token)->postJson("/api/v1/fieldops/complexes/{$complex->id}/media", [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_store_rejects_image_in_documents_collection(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();

        $this->withToken($token)->postJson("/api/v1/fieldops/complexes/{$complex->id}/media", [
            'collection' => 'documents',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ])->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_store_rejects_oversized_photo(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();

        $this->withToken($token)->postJson("/api/v1/fieldops/complexes/{$complex->id}/media", [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->image('big.jpg')->size(10241),
        ])->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_store_returns_404_for_nonexistent_model(): void
    {
        [, $token] = $this->user();

        $this->withToken($token)->postJson('/api/v1/fieldops/complexes/99999/media', [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ])->assertStatus(404);
    }

    public function test_store_requires_authentication(): void
    {
        $complex = Complex::factory()->create();

        $this->postJson("/api/v1/fieldops/complexes/{$complex->id}/media", [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ])->assertStatus(401);
    }

    // ── authorization (CLA-498) ──────────────────────────────────────────────

    // Broad view access (fieldops.view-all-clients, granted to financial_manager/
    // hr_manager/viewer per the CLA-496 matrix) is not enough on its own — the
    // capability permission is separate and must also be present. Cross-tenant
    // scoping is covered instead in FieldOpsTenantAuthorizationTest, which already
    // has the two-client topology fixtures this check needs.
    public function test_store_requires_fieldops_media_even_with_broad_view_access(): void
    {
        $user = UserFactory::new()->create();
        Role::findOrCreate('financial_manager', 'web');
        $user->assignRole('financial_manager');
        $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        $token = $user->createToken('test')->plainTextToken;

        $complex = Complex::factory()->create();

        $this->withToken($token)->postJson("/api/v1/fieldops/complexes/{$complex->id}/media", [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ])->assertForbidden();

        $this->assertCount(0, $complex->fresh()->getMedia('photos'));
    }

    // luminaire-frames is a real FieldOps model but was never part of the media
    // route's whitelist (Routes/api.php's ->where('modelType', ...) constraint) —
    // confirms the route itself rejects it (404, request never reaches the
    // controller), no code change needed for this case.
    public function test_store_rejects_a_model_type_outside_the_media_whitelist(): void
    {
        [, $token] = $this->user();

        $this->withToken($token)->postJson('/api/v1/fieldops/luminaire-frames/1/media', [
            'collection' => 'photos',
            'file'       => UploadedFile::fake()->image('photo.jpg'),
        ])->assertStatus(404);
    }

    // ── show (stream) ─────────────────────────────────────────────────────────

    public function test_show_streams_the_file(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();
        $complex->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');
        $media = $complex->fresh()->getMedia('photos')->first();

        $this->withToken($token)->getJson("/api/v1/fieldops/media/{$media->id}")
            ->assertStatus(200)
            ->assertHeader('content-type', 'image/jpeg');
    }

    public function test_show_requires_authentication(): void
    {
        $complex = Complex::factory()->create();
        $complex->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');
        $media = $complex->fresh()->getMedia('photos')->first();

        $this->getJson("/api/v1/fieldops/media/{$media->id}")->assertStatus(401);
    }

    public function test_show_returns_404_for_nonexistent_media(): void
    {
        [, $token] = $this->user();

        $this->withToken($token)->getJson('/api/v1/fieldops/media/99999')->assertStatus(404);
    }

    // ── admin web route (Filament backoffice galleries) ─────────────────────────
    // Reproduces a real bug found via manual QA: the infolist gallery blades used
    // to call $media->getUrl() directly, which 404s for the private 'local' disk
    // (no public URL mapping). These assert the session-authenticated route the
    // blades were fixed to use instead.

    public function test_admin_media_route_streams_the_file_for_panel_users(): void
    {
        $user = UserFactory::new()->create();
        Role::findOrCreate('super_admin', 'web');
        $user->assignRole('super_admin');

        $complex = Complex::factory()->create();
        $complex->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');
        $media = $complex->fresh()->getMedia('photos')->first();

        $this->actingAs($user)->get("/fieldops/media/{$media->id}")
            ->assertStatus(200)
            ->assertHeader('content-type', 'image/jpeg');
    }

    public function test_admin_media_route_requires_authentication(): void
    {
        $complex = Complex::factory()->create();
        $complex->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');
        $media = $complex->fresh()->getMedia('photos')->first();

        $this->get("/fieldops/media/{$media->id}")->assertRedirect();
    }

    // Guards against reintroducing the project_manager/client panel bypass from
    // CLA-205: `auth` alone isn't enough here, since it doesn't know about
    // hasPanelAccess() — only EnsurePanelAccess does.
    public function test_admin_media_route_blocks_users_without_panel_access(): void
    {
        $user = UserFactory::new()->create();
        Role::findOrCreate('client', 'web');
        $user->assignRole('client');

        $complex = Complex::factory()->create();
        $complex->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');
        $media = $complex->fresh()->getMedia('photos')->first();

        $this->actingAs($user)->get("/fieldops/media/{$media->id}")
            ->assertRedirect(route('auth.no-access'));
    }

    // ── destroy ───────────────────────────────────────────────────────────────

    public function test_destroy_removes_media(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();
        $complex->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');
        $media = $complex->fresh()->getMedia('photos')->first();

        $this->withToken($token)->deleteJson("/api/v1/fieldops/media/{$media->id}")
            ->assertStatus(204);

        $this->assertCount(0, $complex->fresh()->getMedia('photos'));
    }

    public function test_destroy_requires_authentication(): void
    {
        $complex = Complex::factory()->create();
        $complex->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');
        $media = $complex->fresh()->getMedia('photos')->first();

        $this->deleteJson("/api/v1/fieldops/media/{$media->id}")->assertStatus(401);
    }

    // ── destroy authorization (CLA-813 B1b) ─────────────────────────────────────

    /** @return array{0: Complex, 1: \Spatie\MediaLibrary\MediaCollections\Models\Media} */
    private function complexWithPhoto(?FoClient $client = null): array
    {
        $complex = Complex::factory()->create($client ? ['client_id' => $client->id] : []);
        $complex->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');

        return [$complex, $complex->fresh()->getMedia('photos')->first()];
    }

    private function scopedUser(string $role, ?FoClient $client, array $permissions = [], bool $broad = false): string
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = UserFactory::new()->create();
        $user->assignRole($role);

        if ($broad) {
            $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        }

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        if ($client) {
            $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);
        }

        return $user->createToken('test')->plainTextToken;
    }

    public function test_destroy_is_forbidden_for_read_only_roles_and_keeps_the_media(): void
    {
        [$complex, $media] = $this->complexWithPhoto();

        foreach (['viewer', 'financial_manager', 'hr_manager'] as $role) {
            $token = $this->scopedUser($role, null, [], broad: true);

            $this->withToken($token)->deleteJson("/api/v1/fieldops/media/{$media->id}")
                ->assertForbidden();

            $this->assertDatabaseHas('media', ['id' => $media->id]);
            $this->assertCount(1, $complex->fresh()->getMedia('photos'));
        }
    }

    public function test_destroy_is_forbidden_for_a_technician_without_the_media_permission(): void
    {
        $client = FoClient::factory()->create();
        [$complex, $media] = $this->complexWithPhoto($client);
        $token = $this->scopedUser('technician', $client);
        Role::findByName('technician', 'web')->revokePermissionTo('fieldops.media');

        $this->withToken($token)->deleteJson("/api/v1/fieldops/media/{$media->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('media', ['id' => $media->id]);
    }

    public function test_destroy_by_a_technician_in_scope_deletes_the_media(): void
    {
        $client = FoClient::factory()->create();
        [$complex, $media] = $this->complexWithPhoto($client);
        $token = $this->scopedUser('technician', $client, ['fieldops.media']);

        $this->withToken($token)->deleteJson("/api/v1/fieldops/media/{$media->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('media', ['id' => $media->id]);
    }

    public function test_destroy_by_project_manager_and_admin_in_scope_deletes_the_media(): void
    {
        $client = FoClient::factory()->create();

        foreach (['project_manager', 'admin'] as $role) {
            [, $media] = $this->complexWithPhoto($client);
            $token = $this->scopedUser($role, $client, ['fieldops.media']);

            $this->withToken($token)->deleteJson("/api/v1/fieldops/media/{$media->id}")
                ->assertNoContent();

            $this->assertDatabaseMissing('media', ['id' => $media->id]);
        }
    }

    public function test_destroy_by_a_client_role_user_of_the_owning_client_is_forbidden(): void
    {
        $client = FoClient::factory()->create();
        [$complex, $media] = $this->complexWithPhoto($client);
        $path = $media->getPath();
        $token = $this->scopedUser('client', $client);

        $this->withToken($token)->deleteJson("/api/v1/fieldops/media/{$media->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('media', ['id' => $media->id]);
        $this->assertCount(1, $complex->fresh()->getMedia('photos'));
        $this->assertFileExists($path);
    }

    public function test_destroy_by_a_technician_of_another_client_is_forbidden(): void
    {
        $owner = FoClient::factory()->create();
        $other = FoClient::factory()->create();
        [$complex, $media] = $this->complexWithPhoto($owner);
        $token = $this->scopedUser('technician', $other, ['fieldops.media']);

        $this->withToken($token)->deleteJson("/api/v1/fieldops/media/{$media->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('media', ['id' => $media->id]);
    }

    // ── JSON resource shape ──────────────────────────────────────────────────

    public function test_show_complex_includes_photos_and_documents_keys(): void
    {
        [, $token] = $this->user();
        $complex = Complex::factory()->create();
        $complex->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');

        $response = $this->withToken($token)->getJson("/api/v1/fieldops/complexes/{$complex->id}")
            ->assertOk();

        $response->assertJsonCount(1, 'data.photos');
        $response->assertJsonPath('data.documents', []);
        $this->assertNotNull($response->json('data.photos.0.thumb_url'));
    }

    public function test_unauthenticated_destroy_is_401(): void
    {
        $this->deleteJson('/api/v1/fieldops/media/999999')->assertUnauthorized();
    }
}
