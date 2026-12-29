<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\ProductMirror;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** MAG-28 S3–S6: the photos reach the app through /api (the app origin proxies only /api and /sanctum). */
class PhotoRoutesApiTest extends TestCase
{
    use RefreshDatabase;
    use WritesToFakeCafca;

    private const BASE = '/api/v1/magazijn';

    private User $user;

    private Product $product;

    private Candidate $candidate;

    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
        Storage::fake('public');
        $this->user = User::factory()->create(['is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
        app(ProductMirror::class)->sync();
        $this->product = Product::firstWhere('reference', 'GEREED-100');
        $this->candidate = $this->makeCandidate();
    }

    private function makeCandidate(): Candidate
    {
        return Candidate::create(['description' => 'Iets', 'status' => 'pending', 'reported_by' => $this->user->id, 'source' => 'app']);
    }

    /** Stores a real image on the model and returns [media, the exact bytes of the stored file]. */
    private function attach(Product|Candidate $model, string $name = 'a.jpg', int $size = 40): array
    {
        $file = UploadedFile::fake()->image($name, $size, $size);
        $bytes = file_get_contents($file->getPathname());

        return [$model->addMedia($file)->toMediaCollection('photos'), $bytes];
    }

    private function productPhoto(?Product $product = null, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->get(self::BASE.'/products/'.($product ?? $this->product)->id.'/photo');
    }

    private function candidatePhoto(Candidate $candidate, int|string $mediaId, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->get(self::BASE."/candidates/{$candidate->id}/photos/{$mediaId}");
    }

    private function assertImage($response, string $bytes, string $mime): void
    {
        $response->assertOk();
        $this->assertSame($bytes, $response->streamedContent());
        $this->assertSame($mime, $response->headers->get('Content-Type'));
        $this->assertSame('86400', $response->headers->getCacheControlDirective('max-age'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertFalse($response->headers->hasCacheControlDirective('public'));
        $this->assertFalse($response->isRedirection());
        // The browser never second-guesses the stored image type
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    // S3
    public function test_a_product_photo_is_streamed_with_its_bytes_and_mime_type(): void
    {
        [, $bytes] = $this->attach($this->product, 'a.jpg');

        $this->assertImage($this->productPhoto(), $bytes, 'image/jpeg');
    }

    public function test_the_latest_product_photo_wins(): void
    {
        $this->attach($this->product, 'old.jpg', 30);
        [, $newest] = $this->attach($this->product, 'new.png', 60);

        $this->assertImage($this->productPhoto(), $newest, 'image/png');
    }

    public function test_a_guest_of_the_app_gets_the_photo_too(): void
    {
        $this->bootGuest();
        [, $bytes] = $this->attach($this->product);

        $this->spa()->get(self::BASE.'/products/'.$this->product->id.'/photo')->tap(fn ($r) => $this->assertImage($r, $bytes, 'image/jpeg'));
    }

    public function test_a_product_without_a_photo_is_a_404_never_a_redirect(): void
    {
        $this->productPhoto()->assertNotFound();
        $this->attach($this->candidate); // a photo of something else does not count
        $this->productPhoto()->assertNotFound();
    }

    public function test_an_unknown_or_non_numeric_product_is_a_404(): void
    {
        $this->actingAs($this->user)->get(self::BASE.'/products/999999/photo')->assertNotFound();
        $this->actingAs($this->user)->get(self::BASE.'/products/abc/photo')->assertNotFound();
        $this->actingAs($this->user)->get(self::BASE.'/products/..%2F..%2Fetc%2Fpasswd/photo')->assertNotFound();
    }

    public function test_a_missing_file_on_disk_is_a_404(): void
    {
        [$media] = $this->attach($this->product);
        Storage::disk('public')->delete($media->getPathRelativeToRoot());

        $this->productPhoto()->assertNotFound();
    }

    public function test_only_the_photos_collection_is_served(): void
    {
        $file = UploadedFile::fake()->image('x.jpg');
        $this->product->addMedia($file)->toMediaCollection('default');

        $this->productPhoto()->assertNotFound();
    }

    // S4
    public function test_a_candidate_photo_is_streamed_with_its_bytes_and_mime_type(): void
    {
        [$media, $bytes] = $this->attach($this->candidate, 'c.png');

        $this->assertImage($this->candidatePhoto($this->candidate, $media->id), $bytes, 'image/png');
    }

    public function test_a_guest_of_the_app_gets_the_candidate_photo_too(): void
    {
        $this->bootGuest();
        [$media, $bytes] = $this->attach($this->candidate);

        $this->spa()->get(self::BASE."/candidates/{$this->candidate->id}/photos/{$media->id}")->tap(fn ($r) => $this->assertImage($r, $bytes, 'image/jpeg'));
    }

    public function test_a_media_of_another_candidate_a_product_or_nothing_is_a_404(): void
    {
        $other = $this->makeCandidate();
        [$mine] = $this->attach($this->candidate);
        [$theirs] = $this->attach($other);
        [$ofProduct] = $this->attach($this->product);
        $this->candidate->addMedia(UploadedFile::fake()->image('d.jpg'))->toMediaCollection('default');
        $defaultMedia = $this->candidate->getMedia('default')->first();

        $this->candidatePhoto($this->candidate, $mine->id)->assertOk();
        $this->candidatePhoto($this->candidate, $theirs->id)->assertNotFound();
        $this->candidatePhoto($other, $mine->id)->assertNotFound();
        $this->candidatePhoto($this->candidate, $ofProduct->id)->assertNotFound();
        $this->candidatePhoto($this->candidate, $defaultMedia->id)->assertNotFound();
        $this->candidatePhoto($this->candidate, 999999)->assertNotFound();
        $this->candidatePhoto($this->candidate, 'abc')->assertNotFound();
        $this->candidatePhoto($this->candidate, '..%2F..%2F.env')->assertNotFound();
        $this->actingAs($this->user)->get(self::BASE.'/candidates/999999/photos/'.$mine->id)->assertNotFound();
    }

    // Access: the same as every other Magazijn API route
    public function test_no_session_is_a_401_on_both_routes(): void
    {
        [$media] = $this->attach($this->candidate);
        $this->attach($this->product);

        $this->getJson(self::BASE.'/products/'.$this->product->id.'/photo')->assertUnauthorized();
        $this->getJson(self::BASE."/candidates/{$this->candidate->id}/photos/{$media->id}")->assertUnauthorized();
    }

    public function test_a_user_outside_magazijn_is_a_403_on_both_routes(): void
    {
        $outsider = User::factory()->create(['is_active' => true, 'organization_id' => Organization::claesenId()]);
        $outsider->assignRole(Role::findOrCreate('admin', 'web'));
        [$media] = $this->attach($this->candidate);
        $this->attach($this->product);

        $this->actingAs($outsider)->getJson(self::BASE.'/products/'.$this->product->id.'/photo')->assertForbidden();
        $this->actingAs($outsider)->getJson(self::BASE."/candidates/{$this->candidate->id}/photos/{$media->id}")->assertForbidden();
    }

    public function test_the_routes_have_their_own_limit_of_240_a_minute(): void
    {
        [$media] = $this->attach($this->candidate);
        $this->attach($this->product);

        foreach (range(1, 240) as $ignored) {
            $this->productPhoto()->assertOk();
        }
        $this->productPhoto()->assertStatus(429);
        // the same counter serves both routes, but no other route is touched by it
        $this->candidatePhoto($this->candidate, $media->id)->assertStatus(429);
        $this->actingAs($this->user)->getJson(self::BASE.'/summary')->assertOk();
    }

    // S5: the payload points at the API
    public function test_the_product_payload_points_at_the_photo_route_with_the_media_id_as_version(): void
    {
        $this->assertNull($this->actingAs($this->user)->getJson(self::BASE.'/products?search=GEREED')->json('data.0.photo_url'));

        [$first] = $this->attach($this->product, 'a.jpg');
        $url = $this->actingAs($this->user)->getJson(self::BASE.'/products?search=GEREED')->json('data.0.photo_url');
        $this->assertSame("/api/v1/magazijn/products/{$this->product->id}/photo?v={$first->id}", $url);

        [$second] = $this->attach($this->product, 'b.png');
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(
            "/api/v1/magazijn/products/{$this->product->id}/photo?v={$second->id}",
            $this->actingAs($this->user)->getJson(self::BASE.'/products?search=GEREED')->json('data.0.photo_url'),
        );
    }

    public function test_the_product_photo_url_is_a_path_the_app_can_load_as_given(): void
    {
        [, $bytes] = $this->attach($this->product);
        $url = $this->actingAs($this->user)->getJson(self::BASE.'/products?search=GEREED')->json('data.0.photo_url');

        $this->assertStringStartsWith('/api/v1/magazijn/', $url);
        $this->assertImage($this->actingAs($this->user)->get($url), $bytes, 'image/jpeg');
    }

    public function test_the_candidate_payload_points_at_the_photo_route(): void
    {
        [$a] = $this->attach($this->candidate, 'a.jpg');
        [$b] = $this->attach($this->candidate, 'b.png');

        $photos = $this->actingAs($this->user)->getJson(self::BASE.'/candidates')->json('data.0.photos');

        $this->assertSame([
            ['id' => $a->id, 'url' => "/api/v1/magazijn/candidates/{$this->candidate->id}/photos/{$a->id}"],
            ['id' => $b->id, 'url' => "/api/v1/magazijn/candidates/{$this->candidate->id}/photos/{$b->id}"],
        ], $photos);
    }

    public function test_uploading_a_photo_answers_with_the_api_url(): void
    {
        $response = $this->actingAs($this->user)->post(self::BASE.'/products/'.$this->product->id.'/photos', ['photo' => UploadedFile::fake()->image('box.jpg', 80, 80)], ['Accept' => 'application/json'])->assertCreated();
        $media = Media::query()->where('model_id', $this->product->id)->latest('id')->firstOrFail();

        $this->assertSame("/api/v1/magazijn/products/{$this->product->id}/photo?v={$media->id}", $response->json('photo_url'));
    }

    /** The app is a stateful SPA origin (session + XSRF), as in production. */
    private function spa(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost']);
    }

    private function bootGuest(): void
    {
        $this->mirrorCafcaUsers();
        config(['magazijn.guest.enabled' => true]);
        $this->spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
    }
}
