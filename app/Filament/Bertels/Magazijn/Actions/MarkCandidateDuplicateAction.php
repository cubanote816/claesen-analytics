<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\Rule;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Services\CandidateResolver;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * MAG-32 S6: "Dubbel van kandidaat…" — this pending candidate repeats another one (a double tap in the app). The original
 * is picked among the other candidates that are pending or created in CAFCA; CandidateResolver closes the duplicate
 * and, when the original has no count, adds the duplicate's latest valid count to it.
 */
class MarkCandidateDuplicateAction
{
    /** The statuses an original can have. */
    private const ORIGINALS = [Candidate::PENDING, Candidate::CREATED_IN_CAFCA];

    public static function make(): Action
    {
        return Action::make('mark_duplicate')
            ->label(fn (): string => __('magazijn.candidates.actions.mark_duplicate'))
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->visible(fn (Candidate $record): bool => MagazijnAccess::allows() && $record->isPending())
            ->modalHeading(fn (Candidate $record): string => __('magazijn.candidates.actions.mark_duplicate').' — '.$record->description)
            ->modalDescription(fn (): string => __('magazijn.candidates.modal.mark_duplicate_description'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.candidates.actions.mark_duplicate_submit'))
            ->schema(fn (Candidate $record): array => [
                Select::make('original_id')
                    ->label(fn (): string => __('magazijn.candidates.fields.original'))
                    ->searchable()
                    ->required()
                    ->getSearchResultsUsing(fn (string $search): array => static::search($search, $record->id))
                    ->getOptionLabelUsing(fn ($value): ?string => static::label(Candidate::find($value)))
                    ->rules([Rule::exists('magazijn_candidates', 'id')->whereIn('status', self::ORIGINALS)->whereNot('id', $record->id)]),
            ])
            ->action(function (array $data, Candidate $record, $livewire): void {
                abort_unless(MagazijnAccess::allows(), 403);

                $outcome = app(CandidateResolver::class)->markDuplicate(
                    $record,
                    Candidate::whereIn('status', self::ORIGINALS)->findOrFail($data['original_id']),
                    auth()->user(),
                );

                if ($livewire instanceof ViewRecord) {
                    $livewire->getRecord()->refresh();
                }

                $notification = Notification::make()->title(__('magazijn.candidates.notifications.duplicate_title'));
                match ($outcome) {
                    CandidateResolver::DUPLICATE_COUNT_MOVED => $notification->body(__('magazijn.candidates.notifications.duplicate_count_moved'))->success(),
                    CandidateResolver::ORIGINAL_ALREADY_COUNTED => $notification->body(__('magazijn.candidates.notifications.original_already_counted'))->warning(),
                    default => $notification->body(__('magazijn.candidates.notifications.duplicate_no_count'))->success(),
                };
                $notification->send();
            });
    }

    /** The originals the office can pick: other candidates that are pending or created in CAFCA, found by description, barcode or supplier reference. @return array<int, string> */
    public static function search(string $search, int $exceptId): array
    {
        $like = '%'.addcslashes(trim($search), '%_\\').'%';

        return Candidate::query()->whereIn('status', self::ORIGINALS)->whereNot('id', $exceptId)
            ->whereAny(['description', 'barcode', 'supplier_reference'], 'like', $like)
            ->orderByDesc('id')->limit(30)->get()
            ->mapWithKeys(fn (Candidate $candidate): array => [$candidate->id => static::label($candidate)])->all();
    }

    /** "#12 Spot buiten 20W zwart · 5400000000099 · SP-20-B (Waiting)" */
    private static function label(?Candidate $candidate): ?string
    {
        if ($candidate === null) {
            return null;
        }

        return sprintf(
            '#%d %s%s (%s)',
            $candidate->id,
            $candidate->description,
            implode('', array_map(fn (string $part): string => ' · '.$part, array_filter([$candidate->barcode, $candidate->supplier_reference]))),
            __("magazijn.candidates.statuses.{$candidate->status}"),
        );
    }
}
