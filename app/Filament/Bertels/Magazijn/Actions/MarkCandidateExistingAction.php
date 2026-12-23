<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\Rule;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\CandidateResolver;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * MAG-11 S5: "Is bestaand artikel X". Picks the existing article (the top suggestion is prefilled) and closes
 * the candidate through CandidateResolver, which moves the latest count to the product via StockCounter.
 */
class MarkCandidateExistingAction
{
    public static function make(): Action
    {
        return Action::make('mark_existing')
            ->label(fn (): string => __('magazijn.candidates.actions.mark_existing'))
            ->icon('heroicon-o-link')
            ->visible(fn (Candidate $record): bool => MagazijnAccess::allows() && $record->isPending())
            ->modalHeading(fn (Candidate $record): string => __('magazijn.candidates.actions.mark_existing').' — '.$record->description)
            ->modalDescription(fn (): string => __('magazijn.candidates.modal.mark_existing_description'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.candidates.actions.mark_existing_submit'))
            ->fillForm(fn (Candidate $record): array => ['product_id' => $record->suggestion_type === 'product' ? $record->suggestion_id : null])
            ->schema([
                Select::make('product_id')
                    ->label(fn (): string => __('magazijn.candidates.fields.matched_product'))
                    ->searchable()
                    ->required()
                    ->getSearchResultsUsing(fn (string $search): array => static::search($search))
                    ->getOptionLabelUsing(fn ($value): ?string => static::label(Product::find($value)))
                    ->rules([Rule::exists('magazijn_products', 'id')->where('is_active', true)]),
            ])
            ->action(function (array $data, Candidate $record, $livewire): void {
                abort_unless(MagazijnAccess::allows(), 403);

                $outcome = app(CandidateResolver::class)->markExisting($record, Product::where('is_active', true)->findOrFail($data['product_id']), auth()->user());

                if ($livewire instanceof ViewRecord) {
                    $livewire->getRecord()->refresh();
                }

                $notification = Notification::make()->title(__('magazijn.candidates.notifications.existing_title'));
                match ($outcome) {
                    CandidateResolver::MOVED => $notification->body(__('magazijn.candidates.notifications.count_moved'))->success(),
                    CandidateResolver::PRODUCT_ALREADY_COUNTED => $notification->body(__('magazijn.candidates.notifications.product_already_counted'))->warning(),
                    default => $notification->success(),
                };
                $notification->send();
            });
    }

    /** @return array<int, string> */
    private static function search(string $search): array
    {
        $like = '%'.addcslashes(trim($search), '%_\\').'%';

        return Product::query()->where('is_active', true)
            ->whereAny(['reference', 'supplier_reference', 'barcode', 'name', 'cafca_id'], 'like', $like)
            ->orderBy('reference')->limit(30)->get()
            ->mapWithKeys(fn (Product $product): array => [$product->id => static::label($product)])->all();
    }

    private static function label(?Product $product): ?string
    {
        return $product === null ? null : $product->reference.' — '.$product->name;
    }
}
