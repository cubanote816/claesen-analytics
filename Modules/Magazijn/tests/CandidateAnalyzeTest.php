<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Intelligence\TextGeneration\Drivers\FakeTextGenerationDriver;
use Modules\Magazijn\Ai\ProductPhotoReader;
use Modules\Magazijn\Ai\ProductPhotoReading;
use Modules\Magazijn\Exceptions\ProductPhotoReadException;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\Barcode;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** MAG-15 S3–S5: "Invullen met AI" — the photos of a box are read by an AI provider (always faked here). */
class CandidateAnalyzeTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private const URL = '/api/v1/magazijn/candidates/analyze';

    private const SCHEMA_FIELDS = ['description', 'brand', 'supplier_reference', 'unit', 'barcode'];

    private User $user;

    private FakeTextGenerationDriver $ai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        Storage::fake('public');
        config([
            'magazijn.ai.enabled' => true,
            // The provider is configuration: here the canned one of Intelligence (never a real provider)
            'intelligence.ai.tasks.product_photo_analysis' => ['provider' => 'fake', 'model' => 'fake-vision'],
        ]);
        $this->ai = app(FakeTextGenerationDriver::class);
        $this->user = $this->officeUser();
    }

    /** @param  array<string, mixed>  $fields */
    private function read(array $fields = []): array
    {
        return $fields + ['description' => null, 'brand' => null, 'supplier_reference' => null, 'unit' => null, 'barcode' => null];
    }

    private function photos(int $count = 1): array
    {
        return ['photos' => array_map(fn (int $i) => UploadedFile::fake()->image("box$i.jpg", 40, 40), range(1, $count))];
    }

    /** A real file whose content is text: the fake upload only looks at the name. */
    private function textFileNamedJpg(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'magazijn-ai');
        file_put_contents($path, 'not an image');
        $this->beforeApplicationDestroyed(static fn () => @unlink($path));

        return new UploadedFile($path, 'box.jpg', 'image/jpeg', null, true);
    }

    private function analyze(?array $body = null, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->postJson(self::URL, $body ?? $this->photos(2));
    }

    // S4 — kill switch
    public function test_disabled_is_503_ai_disabled_and_nothing_reaches_the_provider(): void
    {
        config(['magazijn.ai.enabled' => false]);

        $this->analyze()->assertStatus(503)->assertExactJson(['error' => 'ai_disabled']);

        $this->assertSame([], $this->ai->requests);
    }

    public function test_the_kill_switch_is_off_by_default(): void
    {
        $this->assertFalse(
            (require base_path('Modules/Magazijn/config/config.php'))['ai']['enabled'],
            'MAGAZIJN_AI_ENABLED is off unless the environment says otherwise',
        );
    }

    // S4 — validation
    public function test_invalid_uploads_are_422_and_never_reach_the_provider(): void
    {
        $cases = [
            'no photos' => [],
            'zero photos' => ['photos' => []],
            'four photos' => $this->photos(4),
            'a pdf' => ['photos' => [UploadedFile::fake()->create('box.pdf', 10, 'application/pdf')]],
            'a text file named .jpg' => ['photos' => [$this->textFileNamedJpg()]],
            'over 5 MB' => ['photos' => [UploadedFile::fake()->image('big.jpg')->size(5121)]],
            'photos is not a list' => ['photos' => 'x'],
        ];

        foreach ($cases as $label => $body) {
            $this->assertSame(422, $this->analyze($body)->getStatusCode(), $label);
            $this->assertSame([], $this->ai->requests, $label);
        }
    }

    public function test_one_to_three_jpeg_png_or_webp_photos_are_accepted(): void
    {
        foreach ([1, 2, 3] as $count) {
            $this->ai->queueJson($this->read());
            $this->analyze($this->photos($count))->assertOk();
        }
        $this->ai->queueJson($this->read());
        $this->analyze(['photos' => [
            UploadedFile::fake()->image('a.png', 20, 20), UploadedFile::fake()->image('b.webp', 20, 20), UploadedFile::fake()->image('c.jpeg', 20, 20),
        ]])->assertOk();

        $this->assertSame([1, 2, 3, 3], array_map(fn ($request) => count($request->images), $this->ai->requests));
    }

    // S4 — happy path
    // Production (2026-12-24): Anthropic answered 400 "`temperature` is deprecated for this model."
    // for claude-sonnet-5-5 — no request of this feature may carry a temperature, on either pass.
    public function test_no_request_carries_a_temperature_because_current_models_refuse_it(): void
    {
        $this->product('ARM-LED-400')->update(['brand' => 'Philips', 'name' => 'Wandlamp buiten antraciet IP54']);
        $this->ai->queueJson($this->read(['description' => 'wandlamp', 'brand' => 'philips', 'supplier_reference' => null, 'unit' => null, 'barcode' => null]));
        $this->ai->queueJson(['description' => 'Wandlamp buiten antraciet']);

        $this->analyze()->assertOk();

        $this->assertCount(2, $this->ai->requests);
        $this->assertSame([null, null], array_map(fn ($request) => $request->temperature, $this->ai->requests));
    }

    public function test_the_fields_are_mapped_and_the_provider_and_model_are_reported(): void
    {
        $this->ai->queueJson($this->read([
            'description' => 'Wandlamp buiten antraciet', 'brand' => 'Philips', 'supplier_reference' => 'WL-100', 'unit' => 'st', 'barcode' => '4006381333931',
        ]));

        $this->analyze()->assertOk()->assertExactJson([
            'fields' => ['description' => 'Wandlamp buiten antraciet', 'brand' => 'Philips', 'supplier_reference' => 'WL-100', 'unit' => 'st', 'barcode' => '4006381333931'],
            'provider' => 'fake',
            'model' => 'fake-vision',
        ]);

        $request = $this->ai->requests[0];
        $this->assertSame('product_photo_analysis', $request->task);
        $this->assertCount(2, $request->images);
        $this->assertSame('image/jpeg', $request->images[0]['media_type']);
        $this->assertNotSame('', $request->images[0]['data']);
        $this->assertNotNull($request->jsonSchema);
        $this->assertSame(self::SCHEMA_FIELDS, array_keys($request->jsonSchema['properties']));
        $this->assertSame(self::SCHEMA_FIELDS, $request->jsonSchema['required']);
    }

    public function test_what_is_not_readable_stays_null_and_blank_text_counts_as_not_readable(): void
    {
        $this->ai->queueJson($this->read(['description' => '  Kabelgoot  ', 'supplier_reference' => '   ']));

        $this->analyze()->assertOk()->assertJsonPath('fields', ['description' => 'Kabelgoot', 'brand' => null, 'supplier_reference' => null, 'unit' => null, 'barcode' => null]);
    }

    // S5 — barcode
    public function test_a_barcode_is_kept_only_with_a_valid_check_digit(): void
    {
        $expect = [
            '4006381333931' => '4006381333931', // EAN-13
            '96385074' => '96385074', // EAN-8
            '036000291452' => '036000291452', // UPC-A
            '4006 3813 33931' => '4006381333931', // spaces of the label are removed
            '4006381333932' => null, // wrong check digit
            '12345' => null, // not a barcode length
            '400638133393A' => null, // not only digits
        ];

        foreach ($expect as $read => $kept) {
            $this->ai->queueJson($this->read(['barcode' => (string) $read]));
            $this->analyze()->assertOk()->assertJsonPath('fields.barcode', $kept);
        }
    }

    public function test_the_check_digit_rule_is_one_helper_next_to_the_other_barcode_rules(): void
    {
        $this->assertTrue(Barcode::isValid('4006381333931'));
        $this->assertTrue(Barcode::isValid('96385074'));
        $this->assertTrue(Barcode::isValid('036000291452'));
        $this->assertFalse(Barcode::isValid('4006381333932'));
        $this->assertFalse(Barcode::isValid(''));
        $this->assertFalse(Barcode::isValid('0000000000000x'));
    }

    // S5 — brand and unit follow the mirror
    public function test_the_brand_is_written_like_the_mirror_does_ignoring_case_and_spaces(): void
    {
        foreach (['LUMTEC', ' lum tec ', 'Lumtec'] as $read) {
            $this->ai->queueJson($this->read(['description' => 'Iets', 'brand' => $read]));
            $this->ai->queueFailure(); // the same-brand pass is not what this test is about
            $this->analyze()->assertOk()->assertJsonPath('fields.brand', 'Lumtec');
        }

        $this->ai->queueJson($this->read(['brand' => 'Merk Zonder Spiegel']));
        $this->analyze()->assertOk()->assertJsonPath('fields.brand', 'Merk Zonder Spiegel');
    }

    public function test_the_unit_is_one_of_the_units_of_the_mirror_or_null(): void
    {
        $expect = ['ST' => 'st', 'Stuks' => 'st', 'stuk' => 'st', 'm' => 'm', 'meter' => 'm', 'rol' => null, 'doos' => null, 'kilo' => null];

        foreach ($expect as $read => $kept) {
            $this->ai->queueJson($this->read(['unit' => (string) $read]));
            $this->analyze()->assertOk()->assertJsonPath('fields.unit', $kept);
        }
    }

    // S5 — the prompt carries the mirror
    public function test_the_prompt_carries_the_brands_units_and_generic_examples_of_the_mirror(): void
    {
        $this->ai->queueJson($this->read(['brand' => 'Onbekend merk']));

        $this->analyze()->assertOk();

        $this->assertCount(1, $this->ai->requests, 'an unknown brand has no same-brand pass');
        $prompt = $this->ai->requests[0]->prompt;
        $this->assertStringContainsString('Lumtec', $prompt);
        $this->assertStringContainsString('Kabelpro', $prompt);
        $this->assertStringContainsString('Led-armatuur sportveld 400 W', $prompt);
        $this->assertStringContainsString('Grondkabel EXVB 4x16 mm²', $prompt);
        $this->assertStringNotContainsString('Oud artikel', $prompt, 'inactive articles are no examples');
        $this->assertStringContainsString('Dutch', $this->ai->requests[0]->system.$prompt);
        $this->assertStringContainsString('null', $this->ai->requests[0]->system.$prompt);
    }

    public function test_a_recognised_brand_gets_its_own_descriptions_as_examples_and_the_answer_follows(): void
    {
        $this->ai->queueJson($this->read(['description' => 'Led armatuur 400W voor sportvelden', 'brand' => 'lumtec', 'unit' => 'st']));
        $this->ai->queueJson(['description' => 'Led-armatuur sportveld 400 W zwart']);

        $this->analyze()->assertOk()
            ->assertJsonPath('fields.description', 'Led-armatuur sportveld 400 W zwart')
            ->assertJsonPath('fields.brand', 'Lumtec')
            ->assertJsonPath('fields.unit', 'st');

        $this->assertCount(2, $this->ai->requests);
        $second = $this->ai->requests[1];
        $this->assertSame('product_photo_analysis', $second->task);
        $this->assertSame([], $second->images, 'the description pass needs no photos');
        $this->assertStringContainsString('Led-armatuur sportveld 400 W', $second->prompt, 'a real Lumtec description');
        $this->assertStringNotContainsString('Grondkabel', $second->prompt, 'no description of another brand');
        $this->assertStringContainsString('Led armatuur 400W voor sportvelden', $second->prompt, 'the first reading is what is rewritten');
    }

    public function test_the_examples_of_a_brand_are_capped_at_ten(): void
    {
        foreach (range(1, 14) as $i) {
            Product::create([
                'cafca_id' => "X-$i", 'reference' => "LT-X$i", 'name' => "Lumtec voorbeeld nummer $i", 'brand' => 'Lumtec', 'unit' => 'st', 'is_active' => true,
            ]);
        }
        $this->ai->queueJson($this->read(['description' => 'x', 'brand' => 'Lumtec']));
        $this->ai->queueJson(['description' => 'y']);

        $this->analyze()->assertOk();

        $this->assertSame(10, substr_count($this->ai->requests[1]->prompt, 'Lumtec voorbeeld nummer') + substr_count($this->ai->requests[1]->prompt, 'Led-armatuur sportveld 400 W'));
    }

    public function test_when_the_same_brand_pass_fails_the_first_reading_is_kept(): void
    {
        $this->ai->queueJson($this->read(['description' => 'Led armatuur 400W', 'brand' => 'Lumtec']));
        $this->ai->queueFailure();

        $this->analyze()->assertOk()->assertJsonPath('fields.description', 'Led armatuur 400W');
    }

    // S4 — provider failure
    public function test_a_provider_exception_is_502_ai_failed_without_details(): void
    {
        $this->ai->queueFailure();

        $this->analyze()->assertStatus(502)->assertExactJson(['error' => 'ai_failed']);
    }

    public function test_an_answer_that_is_not_the_json_schema_is_502_ai_failed(): void
    {
        $this->ai->queueText('Sorry, ik kan dit niet lezen.');
        $this->analyze()->assertStatus(502)->assertExactJson(['error' => 'ai_failed']);

        $this->ai->queueJson(['description' => 'alleen een stuk']);
        $this->analyze()->assertStatus(502)->assertExactJson(['error' => 'ai_failed']);
    }

    // S4 — throttle
    public function test_the_eleventh_call_in_a_minute_is_429(): void
    {
        foreach (range(1, 10) as $i) {
            $this->ai->queueJson($this->read());
            $this->analyze()->assertOk();
        }

        $this->analyze()->assertStatus(429);
        $this->assertCount(10, $this->ai->requests);
    }

    // S4 — nothing is stored
    public function test_the_photos_and_the_result_are_not_stored(): void
    {
        $this->ai->queueJson($this->read(['description' => 'Iets', 'brand' => 'Lumtec']));
        $this->ai->queueJson(['description' => 'Iets anders']);

        $this->analyze()->assertOk();

        $this->assertSame(0, Candidate::count());
        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    // S4 — access, like every candidate route
    public function test_it_needs_a_session_and_warehouse_access_like_the_other_candidate_routes(): void
    {
        $this->postJson(self::URL, $this->photos())->assertUnauthorized();

        $this->actingAs(User::factory()->create(['is_active' => true, 'organization_id' => Organization::claesenId()])->assignRole(Role::findOrCreate('admin', 'web')))
            ->postJson(self::URL, $this->photos())->assertForbidden();
        $this->actingAs($this->officeUser(['is_active' => false]))->postJson(self::URL, $this->photos())->assertForbidden();

        $this->assertSame([], $this->ai->requests);
    }

    public function test_a_guest_session_can_use_it(): void
    {
        $this->mirrorCafcaUsers();
        config(['magazijn.guest.enabled' => true]);
        $this->withHeaders(['Origin' => 'http://localhost'])->postJson('/api/v1/magazijn/guest/login', ['cafca_user_id' => 6])->assertOk();
        $this->ai->queueJson($this->read(['description' => 'Gastfoto']));

        $this->withHeaders(['Origin' => 'http://localhost'])->postJson(self::URL, $this->photos())
            ->assertOk()->assertJsonPath('fields.description', 'Gastfoto');
    }

    // S3 — the provider is a setting, not code
    public function test_the_model_comes_from_the_intelligence_task_setting(): void
    {
        config(['intelligence.ai.tasks.product_photo_analysis' => ['provider' => 'fake', 'model' => 'another-model']]);
        $this->ai->queueJson($this->read());

        $this->analyze()->assertOk()->assertJsonPath('provider', 'fake')->assertJsonPath('model', 'another-model');
    }

    public function test_another_provider_implementation_can_be_bound_without_touching_the_endpoint(): void
    {
        $this->app->bind(ProductPhotoReader::class, fn () => new class implements ProductPhotoReader
        {
            public function available(): bool
            {
                return true;
            }

            public function read(array $images, string $system, string $prompt, array $schema): ProductPhotoReading
            {
                if (str_contains($prompt, 'explode')) {
                    throw new ProductPhotoReadException('no');
                }

                return new ProductPhotoReading(['description' => 'Van een ander merk AI', 'brand' => null, 'supplier_reference' => null, 'unit' => null, 'barcode' => null], 'openai', 'gpt-vision');
            }
        });

        $this->analyze()->assertOk()
            ->assertJsonPath('provider', 'openai')->assertJsonPath('model', 'gpt-vision')
            ->assertJsonPath('fields.description', 'Van een ander merk AI');
        $this->assertSame([], $this->ai->requests, 'the Intelligence provider was not used');
    }

    // S4 — availability for the app
    public function test_me_tells_the_app_whether_the_ai_assistant_is_available(): void
    {
        config(['services.anthropic.key' => 'present']);
        config(['intelligence.ai.tasks.product_photo_analysis' => ['provider' => 'anthropic', 'model' => 'claude-sonnet-5']]);
        $me = fn () => $this->actingAs($this->user)->getJson('/api/v1/magazijn/me')->assertOk()->json('ai_assistant');

        $this->assertTrue($me(), 'enabled and a provider with credentials');

        config(['magazijn.ai.enabled' => false]);
        $this->assertFalse($me(), 'kill switch off');

        config(['magazijn.ai.enabled' => true, 'services.anthropic.key' => null]);
        $this->assertFalse($me(), 'no API key for the chosen provider');

        config(['services.anthropic.key' => 'present', 'intelligence.ai.tasks.product_photo_analysis' => ['provider' => 'gemini', 'model' => 'gemini-2.5-pro']]);
        $this->assertFalse($me(), 'a provider that cannot read images');
    }
}
