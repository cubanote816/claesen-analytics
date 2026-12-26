<?php

declare(strict_types=1);

namespace Modules\FieldOps\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Services\MaintenanceEquipmentContextService;

/**
 * Tells a client contact that the visit of a work order was planned (`planned`) or that its
 * date changed (`rescheduled`, showing the old and the new date). Never sent by the system on
 * its own: an admin or project manager triggers it (CLA-866, L61), optionally adding a message
 * of their own, shown as plain text (mail lines are HTML-escaped by the mail template; the
 * database payload carries it at the end of `body` and raw in `viewData.message`, for the client
 * app to render as text).
 *
 * Client privacy: the notice carries the site, the equipment and the date only. It never
 * includes the assigned technician (name or e-mail), the instructions, the problem
 * description or any other internal text. All texts come from the `fieldops` lang files and
 * are rendered in the recipient's locale (`User::preferredLocale()`, applied by Laravel).
 */
class WorkOrderVisitScheduledNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const PLANNED = 'planned';

    public const RESCHEDULED = 'rescheduled';

    /** Dates are shown to the client in Belgian time, whatever the server or the user zone. */
    private const TIMEZONE = 'Europe/Brussels';

    private const DATE_FORMAT = 'd/m/Y H:i';

    public int $tries = 3;

    /** An order deleted before the queue runs has no visit left to announce. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        private readonly FoMaintenanceWorkOrder $workOrder,
        private readonly string $event,
        private readonly ?Carbon $previousScheduledFor = null,
        private readonly ?string $message = null,
    ) {
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function via(object $notifiable): array
    {
        $preferences = $notifiable->preferences_data ?? [];
        $databaseEnabled = (bool) data_get($preferences, 'notifications.fieldopsDatabase', true);
        $emailEnabled = (bool) data_get($preferences, 'notifications.fieldopsEmail', true);

        return array_values(array_filter([
            $databaseEnabled ? 'database' : null,
            $emailEnabled && filled($notifiable->email ?? null) ? 'mail' : null,
        ]));
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'format' => 'filament',
            'title' => $this->title(),
            'body' => $this->databaseBody(),
            'duration' => 'persistent',
            'viewData' => [
                'module' => 'fieldops',
                'event' => $this->event,
                'work_order_id' => $this->workOrder->id,
                'scheduled_for' => $this->workOrder->scheduled_for?->toIso8601String(),
                'previous_scheduled_for' => $this->event === self::RESCHEDULED
                    ? $this->previousScheduledFor?->toIso8601String()
                    : null,
                'message' => $this->message,
                'url' => $this->url(),
            ],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->title().' — Claesen Outdoor Lighting Platform')
            ->greeting(__('fieldops::resource.work_order_notifications.mail_greeting', ['name' => $notifiable->name]))
            ->line($this->body());

        $details = $this->details();
        if ($details['site']) {
            $message->line(__('fieldops::resource.client_visit_notifications.site', ['site' => $details['site']]));
        }
        $message->line(__('fieldops::resource.client_visit_notifications.equipment', ['equipment' => $details['equipment']]));
        if ($this->message !== null) {
            $message->line(__('fieldops::resource.client_visit_notifications.message', ['message' => $this->message]));
        }

        $requestId = $this->requestId();

        return $message
            ->action(
                __($requestId
                    ? 'fieldops::resource.client_visit_notifications.open_request'
                    : 'fieldops::resource.client_visit_notifications.open_portal'),
                $this->url(),
            )
            ->line(__('fieldops::resource.client_visit_notifications.footer', ['client' => $this->workOrder->client?->name]));
    }

    private function title(): string
    {
        return __("fieldops::resource.client_visit_notifications.{$this->event}.title");
    }

    private function body(): string
    {
        return __("fieldops::resource.client_visit_notifications.{$this->event}.body", [
            'date' => $this->formatDate($this->workOrder->scheduled_for),
            'previous' => $this->formatDate($this->previousScheduledFor),
        ]);
    }

    /**
     * The client portal shows only `title` and `body` of a database notification (as text), so
     * the sender's message is appended to the body as a last, separate part; `viewData.message`
     * keeps the raw text too. The mail keeps the plain body and its own message line.
     */
    private function databaseBody(): string
    {
        return $this->message === null
            ? $this->body()
            : $this->body()."\n\n".__('fieldops::resource.client_visit_notifications.message', ['message' => $this->message]);
    }

    private function formatDate(?Carbon $date): string
    {
        return $date?->copy()->timezone(self::TIMEZONE)->format(self::DATE_FORMAT) ?? '';
    }

    /**
     * Site and equipment labels, rendered with the current (recipient) locale. A missing
     * piece of equipment degrades to a bare label instead of failing the whole notice.
     *
     * @return array{site: ?string, equipment: string}
     */
    private function details(): array
    {
        try {
            $context = app(MaintenanceEquipmentContextService::class)->resolve(
                (string) $this->workOrder->maintainable_type,
                (int) $this->workOrder->maintainable_id,
            );

            return ['site' => $context['site_label'], 'equipment' => $context['label']];
        } catch (ModelNotFoundException|ValidationException) {
            return ['site' => null, 'equipment' => '#'.$this->workOrder->maintainable_id];
        }
    }

    /** The portal link: the request the order came from, otherwise the portal home. */
    private function url(): string
    {
        $portal = rtrim((string) config('fieldops.client_portal_url'), '/');
        $requestId = $this->requestId();

        return $requestId ? "{$portal}/requests/{$requestId}" : $portal;
    }

    private function requestId(): ?int
    {
        $id = $this->workOrder->serviceRequest()->value('id')
            ?? DB::table('fo_maintenance_request_work_order')
                ->where('work_order_id', $this->workOrder->id)
                ->orderBy('maintenance_request_id')
                ->value('maintenance_request_id');

        return $id === null ? null : (int) $id;
    }
}
