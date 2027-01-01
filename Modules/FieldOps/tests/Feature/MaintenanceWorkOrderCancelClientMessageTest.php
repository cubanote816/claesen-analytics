<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Enums\MaintenanceWorkOrderEventType;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Filament\Resources\MaintenanceWorkOrders\Pages\ViewMaintenanceWorkOrder;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceRequestMessage;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Notifications\ClientRequestNotification;
use Modules\FieldOps\Services\MaintenanceRequestService;
use Modules\FieldOps\Services\MaintenanceWorkOrderService;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-902 (022 F1, owner decision): cancelling a work order separates two texts. The internal
 * reason is mandatory and only the office sees it; the optional message to the client is the
 * only thing the client receives. An empty message gives a neutral text in the requester's
 * language (`users.language`: nl, en, fr or de; anything else English), never the internal reason.
 */
class MaintenanceWorkOrderCancelClientMessageTest extends TestCase
{
    use RefreshDatabase;

    private const INTERNAL = 'Contractor invoice 4471 disputed; the client keeps the old fixture (internal only).';

    private const CLIENT_MESSAGE = 'We will not replace the luminaire this season. Thank you for your patience.';

    /** @var array<string, string> */
    private const NEUTRAL = [
        'nl' => 'We hebben uw melding afgesloten zonder de werken uit te voeren. Neem gerust contact met ons op als u vragen hebt.',
        'en' => 'We have closed your request without carrying out the work. Please contact us if you have any questions.',
        'fr' => 'Nous avons clôturé votre demande sans effectuer l\'intervention. N\'hésitez pas à nous contacter pour toute question.',
        'de' => 'Wir haben Ihre Meldung abgeschlossen, ohne die Arbeiten auszuführen. Bei Fragen kontaktieren Sie uns gerne.',
    ];

    private ?User $office = null;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        foreach (['client', 'admin', 'super_admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        FoMaintenanceType::factory()->corrective()->create();
    }

    public function test_the_client_only_receives_the_message_for_the_client_and_never_the_internal_reason(): void
    {
        [$order, $request, $reporter, $token] = $this->requestWithOrder('nl');
        $this->actingAs($this->office());

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $order->getKey()])
            ->callAction('cancel', ['cancellation_reason' => self::INTERNAL, 'client_message' => self::CLIENT_MESSAGE])
            ->assertHasNoActionErrors();

        $order->refresh();
        self::assertSame(MaintenanceWorkOrderStatus::CANCELLED, $order->status);
        self::assertSame(self::INTERNAL, $order->cancellation_reason);

        $request->refresh();
        self::assertSame(MaintenanceRequestStatus::REJECTED, $request->status);
        self::assertSame(self::CLIENT_MESSAGE, $request->public_response);

        $public = $request->messages()->where('visibility', FoMaintenanceRequestMessage::VISIBILITY_PUBLIC)->pluck('body')->all();
        self::assertContains(self::CLIENT_MESSAGE, $public);
        foreach ($public as $body) {
            self::assertStringNotContainsString(self::INTERNAL, $body);
        }
        $internal = $request->messages()->where('visibility', FoMaintenanceRequestMessage::VISIBILITY_INTERNAL)->pluck('body')->all();
        self::assertSame([self::INTERNAL], $internal, 'the office timeline keeps the internal reason');

        $this->assertClientApiNeverShows($token, $request, self::INTERNAL);
        self::assertSame(self::CLIENT_MESSAGE, $this->clientApi($token, $request)->json('data.public_response'));

        Notification::assertSentToTimes($reporter, ClientRequestNotification::class, 1);
        Notification::assertSentTo($reporter, ClientRequestNotification::class, function (ClientRequestNotification $notification) use ($reporter): bool {
            $payload = $notification->toDatabase($reporter);

            return $payload['body'] === self::CLIENT_MESSAGE
                && ! str_contains(json_encode($payload, JSON_THROW_ON_ERROR), 'invoice 4471')
                && ! str_contains($notification->toMail($reporter)->render()->toHtml(), 'invoice 4471');
        });
    }

    /** @return array<string, array{string}> */
    public static function languages(): array
    {
        return ['nl' => ['nl'], 'fr' => ['fr'], 'en' => ['en'], 'de' => ['de']];
    }

    #[DataProvider('languages')]
    public function test_an_empty_client_message_sends_a_neutral_text_in_the_requesters_language(string $language): void
    {
        [$order, $request, $reporter, $token] = $this->requestWithOrder($language);
        $this->actingAs($this->office());
        // The office works in English: the neutral text must follow the requester, not the actor.
        app()->setLocale('en');

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $order->getKey()])
            ->callAction('cancel', ['cancellation_reason' => self::INTERNAL, 'client_message' => ''])
            ->assertHasNoActionErrors();

        $request->refresh();
        self::assertSame(self::NEUTRAL[$language], $request->public_response);
        self::assertSame(MaintenanceRequestStatus::REJECTED, $request->status);
        self::assertSame(self::INTERNAL, $order->refresh()->cancellation_reason);
        self::assertSame(
            [self::NEUTRAL[$language]],
            $request->messages()->where('type', FoMaintenanceRequestMessage::TYPE_STATUS)->where('body', self::NEUTRAL[$language])->pluck('body')->all(),
        );
        foreach ($request->messages()->where('visibility', FoMaintenanceRequestMessage::VISIBILITY_PUBLIC)->pluck('body') as $body) {
            self::assertStringNotContainsString(self::INTERNAL, $body);
        }
        $this->assertClientApiNeverShows($token, $request, self::INTERNAL);
        Notification::assertSentTo($reporter, ClientRequestNotification::class, fn (ClientRequestNotification $n): bool => $n->toDatabase($reporter)['body'] === self::NEUTRAL[$language]);
    }

    public function test_a_blank_client_message_and_an_unsupported_language_fall_back_to_the_neutral_english_text(): void
    {
        [$order, $request, , $token] = $this->requestWithOrder('es');
        $this->actingAs($this->office());

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $order->getKey()])
            ->callAction('cancel', ['cancellation_reason' => self::INTERNAL, 'client_message' => "  \n "])
            ->assertHasNoActionErrors();

        self::assertSame(self::NEUTRAL['en'], $request->refresh()->public_response);
        $this->assertClientApiNeverShows($token, $request, self::INTERNAL);
    }

    public function test_the_dialog_asks_for_the_two_texts_with_their_helpers_and_the_message_only_for_requests(): void
    {
        [$withRequest] = $this->requestWithOrder('nl');
        $without = $this->orderWithoutRequest();
        $this->actingAs($this->office());

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $withRequest->getKey()])
            ->mountAction('cancel')
            ->assertSchemaComponentVisible('cancellation_reason')
            ->assertSchemaComponentVisible('client_message')
            ->assertSchemaComponentExists('cancellation_reason', checkComponentUsing: fn ($field): bool => (string) $field->getLabel() === 'Cancellation reason (internal)'
                && str_starts_with(self::helperOf($field), 'Only visible to the office')
                && $field->isRequired())
            ->assertSchemaComponentExists('client_message', checkComponentUsing: fn ($field): bool => (string) $field->getLabel() === 'Message to the client'
                && self::helperOf($field) === 'Sent to the client. If empty, they receive a neutral message.'
                && ! $field->isRequired());

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $without->getKey()])
            ->mountAction('cancel')
            ->assertSchemaComponentVisible('cancellation_reason')
            ->assertSchemaComponentHidden('client_message');
    }

    public function test_an_order_without_a_request_has_no_client_message_and_notifies_no_client(): void
    {
        $order = $this->orderWithoutRequest();
        $this->actingAs($this->office());

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $order->getKey()])
            ->callAction('cancel', ['cancellation_reason' => self::INTERNAL])
            ->assertHasNoActionErrors();

        $order->refresh();
        self::assertSame(MaintenanceWorkOrderStatus::CANCELLED, $order->status);
        self::assertSame(self::INTERNAL, $order->cancellation_reason);
        Notification::assertNotSentTo(User::query()->get(), ClientRequestNotification::class);
        self::assertSame(0, FoMaintenanceRequestMessage::query()->count());
    }

    public function test_the_service_ignores_a_client_message_for_an_order_without_a_request(): void
    {
        $order = $this->orderWithoutRequest();

        app(MaintenanceWorkOrderService::class)->cancel($order, $this->office()->id, self::INTERNAL, self::CLIENT_MESSAGE);

        self::assertSame(MaintenanceWorkOrderStatus::CANCELLED, $order->refresh()->status);
        self::assertSame(0, FoMaintenanceRequestMessage::query()->count());
        Notification::assertNotSentTo(User::query()->get(), ClientRequestNotification::class);
    }

    public function test_an_empty_internal_reason_is_a_validation_error_and_cancels_nothing(): void
    {
        [$order, $request, $reporter] = $this->requestWithOrder('nl');
        $messages = $request->messages()->count();
        $this->actingAs($this->office());

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $order->getKey()])
            ->callAction('cancel', ['cancellation_reason' => '', 'client_message' => self::CLIENT_MESSAGE])
            ->assertHasActionErrors(['cancellation_reason' => ['required']]);

        $order->refresh();
        self::assertNotSame(MaintenanceWorkOrderStatus::CANCELLED, $order->status);
        self::assertNull($order->cancellation_reason);
        $request->refresh();
        self::assertNotSame(MaintenanceRequestStatus::REJECTED, $request->status);
        self::assertNull($request->public_response);
        self::assertSame($messages, $request->messages()->count());
        Notification::assertNotSentTo($reporter, ClientRequestNotification::class);
    }

    public function test_cancelling_an_order_without_a_request_still_works_as_before(): void
    {
        $order = $this->orderWithoutRequest();
        $actor = $this->office();

        $cancelled = app(MaintenanceWorkOrderService::class)->cancel($order, $actor->id, self::INTERNAL);

        self::assertSame(MaintenanceWorkOrderStatus::CANCELLED, $cancelled->status);
        self::assertSame(self::INTERNAL, $cancelled->cancellation_reason);
        self::assertSame($actor->id, $cancelled->cancelled_by_user_id);
        self::assertNotNull($cancelled->cancelled_at);
        $event = $cancelled->events()->where('event_type', MaintenanceWorkOrderEventType::CANCELLED)->sole();
        self::assertSame(['reason' => self::INTERNAL], $event->data);
        Notification::assertNotSentTo(User::query()->get(), ClientRequestNotification::class);
    }

    public function test_the_new_texts_exist_in_the_four_languages(): void
    {
        foreach (['en', 'nl', 'fr', 'de'] as $locale) {
            foreach ([
                'work_orders.fields.cancellation_reason',
                'work_orders.fields.cancellation_reason_help',
                'work_orders.fields.cancellation_client_message',
                'work_orders.fields.cancellation_client_message_help',
                'maintenance_requests.work_order_cancelled_neutral',
            ] as $key) {
                self::assertTrue(trans()->hasForLocale("fieldops::resource.{$key}", $locale), "{$locale}: {$key}");
            }
        }
        self::assertSame(self::NEUTRAL['fr'], __('fieldops::resource.maintenance_requests.work_order_cancelled_neutral', [], 'fr'));
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** @return array{0: FoMaintenanceWorkOrder, 1: FoMaintenanceRequest, 2: User, 3: string} */
    private function requestWithOrder(string $language): array
    {
        $client = FoClient::factory()->create(['name' => 'Cancel client']);
        $luminaire = $this->luminaireOf($client);
        $reporter = UserFactory::new()->create(['language' => $language]);
        $reporter->assignRole('client');
        $reporter->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        $request = FoMaintenanceRequest::query()->create([
            'client_id' => $client->id,
            'reported_by_user_id' => $reporter->id,
            'source' => 'client_portal',
            'status' => MaintenanceRequestStatus::RECEIVED,
            'description' => 'The luminaire above court one is dark.',
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $luminaire->id,
        ]);
        $order = app(MaintenanceRequestService::class)->convertToWorkOrder($request, $this->office()->id);

        return [$order->refresh(), $request->refresh(), $reporter, $reporter->createToken('client-portal')->plainTextToken];
    }

    private function orderWithoutRequest(): FoMaintenanceWorkOrder
    {
        $client = FoClient::factory()->create(['name' => 'No request client']);

        return FoMaintenanceWorkOrder::factory()->forMaintainable($this->luminaireOf($client))->create([
            'status' => MaintenanceWorkOrderStatus::PLANNED,
        ]);
    }

    private function luminaireOf(FoClient $client): Luminaire
    {
        $complex = Complex::factory()->create(['client_id' => $client->id]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $structure = Structure::factory()->create();
        $structure->terrains()->attach($terrain);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure);
        $board = ElectricalBoard::factory()->create();
        $board->complexes()->attach($complex);

        return Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);
    }

    /** The helper text of a Filament field: the Text component of its below-content schema. */
    private static function helperOf(\Filament\Forms\Components\Field $field): string
    {
        $text = $field->getChildSchema($field::BELOW_CONTENT_SCHEMA_KEY)?->getComponents()[0] ?? null;

        return $text === null ? '' : (string) $text->getContent();
    }

    private function office(): User
    {
        if ($this->office === null) {
            $this->office = User::factory()->create();
            $this->office->assignRole('super_admin');
        }

        return $this->office;
    }

    private function clientApi(string $token, FoMaintenanceRequest $request): TestResponse
    {
        Auth::forgetGuards();

        return $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-requests/{$request->id}")->assertOk();
    }

    private function assertClientApiNeverShows(string $token, FoMaintenanceRequest $request, string $secret): void
    {
        self::assertStringNotContainsString($secret, $this->clientApi($token, $request)->getContent());
        Auth::forgetGuards();
        $list = $this->withToken($token)->getJson('/api/v1/fieldops/maintenance-requests')->assertOk();
        self::assertStringNotContainsString($secret, $list->getContent());
    }
}
