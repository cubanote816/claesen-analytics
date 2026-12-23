<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use App\Filament\Bertels\Magazijn\Resources\StockResource;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\CafcaWriteBack;
use Modules\Magazijn\Support\CafcaOutcome;
use Throwable;

/**
 * KNX-85 S6.8: "Naar CAFCA" — writes the counted quantity of one product (row, detail page) or of the
 * selected products (bulk) to CAFCA, signed with the CAFCA login of the signed-in office user. Both go
 * through CafcaWriteBack, which re-checks the kill switch and the permission on every call. The
 * confirmation shows the exact before/after per product (a preview: nothing is written yet).
 */
class SendToCafcaAction
{
    /** A bulk send handles at most this many products, so one click cannot hold CAFCA for long. */
    public const MAX_BULK = 200;

    /** Lines shown in the confirmation of a bulk send. */
    private const PREVIEW_LINES = 40;

    public static function make(): Action
    {
        return Action::make('send_to_cafca')
            ->label(fn (): string => __('magazijn.actions.send_to_cafca'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('danger')
            ->visible(fn (Product $record): bool => static::available() && $record->stock !== null)
            ->modalHeading(fn (Product $record): string => __('magazijn.actions.send_to_cafca').' — '.$record->reference)
            ->modalDescription(fn (Product $record): HtmlString => static::describe(collect([$record])))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.actions.send_to_cafca_submit'))
            ->schema(static::schema())
            ->action(function (array $data, Product $record, $livewire): void {
                static::run(collect([$record]), (bool) ($data['force'] ?? false));

                if ($livewire instanceof ViewRecord) {
                    $livewire->getRecord()->refresh()->load('stock.user', 'appLocationBy');
                    $livewire->dispatch('magazijn-location-changed');
                    $livewire->dispatch('magazijn-cafca-written');
                }
            });
    }

    public static function bulk(): BulkAction
    {
        return BulkAction::make('send_to_cafca')
            ->label(fn (): string => __('magazijn.actions.send_to_cafca'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('danger')
            ->visible(fn (): bool => static::available())
            ->deselectRecordsAfterCompletion()
            ->modalHeading(fn (): string => __('magazijn.actions.send_to_cafca'))
            ->modalDescription(fn (Collection $records): HtmlString => static::describe($records))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.actions.send_to_cafca_submit'))
            ->schema(static::schema())
            ->action(fn (array $data, Collection $records) => static::run($records, (bool) ($data['force'] ?? false)));
    }

    /** The kill switch is on and the user has the permission. Hidden otherwise. */
    public static function available(): bool
    {
        return app(CafcaWriteBack::class)->mayWrite(auth()->user());
    }

    /** @return list<Toggle> */
    private static function schema(): array
    {
        return [
            Toggle::make('force')
                ->label(fn (): string => __('magazijn.cafca.force'))
                ->helperText(fn (): string => __('magazijn.cafca.force_help'))
                ->default(false),
        ];
    }

    /** The exact values per product (a preview: nothing is written). @param  Collection<int, Product>  $records */
    public static function describe(Collection $records): HtmlString
    {
        if (! static::available()) {
            return new HtmlString('');
        }

        $writer = app(CafcaWriteBack::class);
        $lines = [];
        foreach ($records->take(self::PREVIEW_LINES) as $product) {
            $lines[] = '<li>'.e(static::line($product, $writer)).'</li>';
        }
        $more = $records->count() - self::PREVIEW_LINES;
        if ($more > 0) {
            $lines[] = '<li>'.e(__('magazijn.cafca.modal.more', ['count' => $more])).'</li>';
        }

        return new HtmlString('<p>'.e(__('magazijn.cafca.modal.intro')).'</p><ul style="list-style: disc; padding-left: 1.25rem; margin-top: .5rem">'.implode('', $lines).'</ul>');
    }

    private static function line(Product $product, CafcaWriteBack $writer): string
    {
        try {
            $outcome = $writer->preview($product, auth()->user());
        } catch (Throwable $e) {
            report($e);
            $outcome = new CafcaOutcome('failed', 'error');
        }

        $label = $product->reference.' — '.$product->name;
        $quantity = $outcome->quantityAfter === null ? '' : StockResource::formatQuantity($outcome->quantityAfter);
        $before = $outcome->quantityBefore === null ? '—' : StockResource::formatQuantity($outcome->quantityBefore);

        return match (true) {
            $outcome->isReady() && $outcome->operation === 'location' => $label.': '.__('magazijn.cafca.modal.location', ['warehouse' => $outcome->warehouse, 'position' => $outcome->position, 'after' => $quantity, 'login' => $outcome->login]),
            $outcome->isReady() => $label.': '.__('magazijn.cafca.modal.stock', ['before' => $before, 'after' => $quantity, 'login' => $outcome->login]),
            default => $label.': '.$outcome->message(),
        };
    }

    /** @param  Collection<int, Product>  $records */
    private static function run(Collection $records, bool $force): void
    {
        abort_unless(app(CafcaWriteBack::class)->mayWrite(auth()->user()), 403);

        if ($records->count() > self::MAX_BULK) {
            Notification::make()->title(__('magazijn.cafca.too_many_title'))->body(__('magazijn.cafca.too_many_body', ['max' => self::MAX_BULK]))->danger()->send();

            return;
        }

        $writer = app(CafcaWriteBack::class);
        $counts = ['sent' => 0, 'changed' => 0, 'no_signature' => 0, 'failed' => 0];
        $problems = [];

        foreach ($records as $product) {
            try {
                $outcome = $writer->send($product, auth()->user(), $force);
            } catch (Throwable $e) {
                report($e);
                $outcome = new CafcaOutcome('failed', 'error');
            }

            $group = match ($outcome->status) {
                'sent' => 'sent',
                'changed', 'moved' => 'changed',
                'no_signature' => 'no_signature',
                default => 'failed',
            };
            $counts[$group]++;
            if ($group !== 'sent') {
                $problems[] = $product->reference.': '.$outcome->message();
            }
        }

        $lines = [];
        foreach ($counts as $group => $count) {
            $lines[] = __("magazijn.cafca.summary.$group").': '.$count;
        }
        $body = implode(' · ', $lines);
        if ($problems !== []) {
            $body .= "\n".implode("\n", array_slice($problems, 0, 10)).(count($problems) > 10 ? "\n…" : '');
        }

        $notification = Notification::make()->title(__('magazijn.cafca.summary.title'))->body($body);
        ($problems === [] ? $notification->success() : ($counts['sent'] > 0 ? $notification->warning() : $notification->danger()))->persistent()->send();
    }
}
