<?php

declare(strict_types=1);

namespace Modules\Intelligence\Notifications;

use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Core\Models\User;
use Modules\Core\Support\MailBrand;
use Modules\Intelligence\Filament\Pages\AiUsageCostsPage;

/**
 * CLA-746 (F5): ONE combined notification per super_admin per run, listing every new
 * AI alert: Filament bell (database) plus a queued branded mail. Same conventions as
 * AccountActivationNotification (brand from the recipient, recipient's language via
 * User::preferredLocale(), queued after commit). It only prints what the alert carries:
 * provider name, EUR amounts, percentages, counts, dates and fixed labels.
 */
class AiAlertsNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param  list<array{provider: string, kind: string, period_key: string, params: array<string, mixed>}>  $alerts */
    public function __construct(private readonly array $alerts)
    {
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title(__('intelligence::ai_alerts.title'))
            ->body(implode('<br>', array_map('e', $this->lines())))
            ->warning()
            ->actions([
                Action::make('view')
                    ->label(__('intelligence::ai_alerts.action'))
                    ->url($this->url()),
            ])
            ->getDatabaseMessage();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brand = MailBrand::forUser($notifiable instanceof User ? $notifiable : null);

        $mail = (new MailMessage)
            ->from($brand['address'], $brand['name'])
            ->subject(__('intelligence::ai_alerts.mail.subject', ['company' => $brand['name']]))
            ->greeting(__('intelligence::ai_alerts.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('intelligence::ai_alerts.mail.intro'));

        foreach ($this->lines() as $line) {
            $mail->line($line);
        }

        return $mail
            ->action(__('intelligence::ai_alerts.action'), $this->url())
            ->salutation(__('intelligence::ai_alerts.mail.salutation'));
    }

    /** @return list<string> one translated line per alert */
    private function lines(): array
    {
        return array_map(fn (array $alert): string => __('intelligence::ai_alerts.lines.'.$alert['kind'], [
            'provider' => __('intelligence::ai_usage.providers.'.$alert['provider']),
            'spend' => $alert['params']['spend_eur'] ?? '',
            'budget' => $alert['params']['budget_eur'] ?? '',
            'percent' => $alert['params']['percent'] ?? '',
            'count' => $alert['params']['count'] ?? '',
            'days' => $alert['params']['days'] ?? '',
            'date' => $alert['params']['expires_at'] ?? '',
        ]), $this->alerts);
    }

    private function url(): string
    {
        return AiUsageCostsPage::getUrl(panel: 'admin');
    }
}
