<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Website\Pages;

use App\Filament\Clusters\Website\Concerns\ShowsSitePublicationState;
use App\Filament\Clusters\Website\WebsiteAccess;
use App\Filament\Clusters\Website\WebsiteCluster;
use App\Filament\Clusters\Website\WebsiteNavigationBadges;
use App\Filament\Clusters\Website\WebsiteNavigationGroups;
use App\Filament\Concerns\NamesValuesForHumans;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Core\Models\Site;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Website\Models\SiteSetting;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Intelligence\Support\LockedTranslationWriter;

/**
 * CLA-611 (gap G8): the human translation review screen — origin side info
 * plus one row per (model, attribute, locale), with the three legitimate
 * human actions: EDIT the translation value, APPROVE it (reviewed), PUBLISH
 * it (published), and RETRANSLATE (explicit override that queues the AI).
 *
 * Status is never hand-editable as a field: every transition here goes
 * through a deliberate action and is audited to the activity log — the
 * public "approved in locale" rule stays DERIVED
 * (TranslationStateService::entityStatusForLocale), never declared.
 *
 * Scoped to the panel's own site (CLA-598 pattern, fail-closed): rows with
 * site_id = null (FieldOps engine bookkeeping) never appear in the default view.
 * CLA-780 S7: a super_admin-only "FieldOps (catalogs)" filter swaps the panel
 * site's rows for exactly those site_id-null rows; nobody else can reach them,
 * not even with a forged filter state (checked server-side).
 */
class TranslationReviewPage extends Page implements HasTable
{
    use InteractsWithTable;
    use NamesValuesForHumans;
    use ShowsSitePublicationState;

    public static function getNavigationGroup(): ?string
    {
        return WebsiteNavigationGroups::label(WebsiteNavigationGroups::PUBLISHING);
    }

    public static function getNavigationSort(): ?int
    {
        return 3;
    }

    /** Traducciones esperando una persona. */
    public static function getNavigationBadge(): ?string
    {
        $waiting = WebsiteNavigationBadges::forTranslationsWaiting();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'info';
    }

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-language';

    protected static ?string $cluster = WebsiteCluster::class;

    protected static ?string $slug = 'translation-review';

    protected string $view = 'website::filament.pages.translation-review';

    public static function canAccess(): bool
    {
        return parent::canAccess() && Site::forPanel() !== null
            && WebsiteAccess::allowsCurrentUser();
    }

    public static function getNavigationLabel(): string
    {
        return __('website.translation_review.label');
    }

    public function getTitle(): string
    {
        return __('website.translation_review.label');
    }

    /** CLA-780 S7: FieldOps catalogs (site_id null) are a platform-level concern. */
    private function canSeeFieldOps(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    private function fieldOpsFilterIsOn(): bool
    {
        return $this->canSeeFieldOps()
            && (bool) ($this->tableFilters['fieldops']['isActive'] ?? false);
    }

    public function table(Table $table): Table
    {
        $siteId = Site::forPanel()?->id;

        return $table
            // A closure, evaluated when the query is used: the FieldOps toggle can change in the
            // same request that builds the table, and record lookups (row actions) re-evaluate it.
            ->query(fn () => TranslationState::query()
                ->when(
                    $this->fieldOpsFilterIsOn(),
                    fn ($query) => $query->whereNull('site_id'),
                    fn ($query) => $query->when($siteId !== null, fn ($q) => $q->where('site_id', $siteId)),
                )
                ->with('translatable')
                ->orderBy('updated_at', 'desc'))
            ->columns([
                TextColumn::make('translatable_label')
                    ->label(__('website.translation_review.fields.subject'))
                    ->getStateUsing(fn (TranslationState $record): string => class_basename($record->translatable_type).' #'.$record->translatable_id
                        // CLA-850: a site setting is named by its key (hours, address_country).
                        .($record->translatable instanceof SiteSetting ? ' · '.$record->translatable->key : '')),
                TextColumn::make('attribute')
                    ->label(__('website.translation_review.fields.attribute'))
                    ->badge(),
                TextColumn::make('locale')
                    ->label(__('website.translation_review.fields.locale'))
                    ->badge(),
                TextColumn::make('status')
                    ->label(__('website.translation_review.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::human('website.translation_review.statuses', $state))
                    ->color(fn (string $state): string => match ($state) {
                        TranslationState::STATUS_PUBLISHED => 'success',
                        TranslationState::STATUS_REVIEWED => 'info',
                        TranslationState::STATUS_FAILED => 'danger',
                        TranslationState::STATUS_STALE => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('error')
                    ->label(__('website.translation_review.fields.error'))
                    ->limit(50)
                    ->placeholder('—'),
                TextColumn::make('updated_at')
                    ->label(__('website.translation_review.fields.updated_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                // The query itself is switched in table(): this toggle only carries the state.
                Filter::make('fieldops')
                    ->label(__('website.translation_review.filters.fieldops'))
                    ->toggle()
                    ->visible(fn (): bool => $this->canSeeFieldOps())
                    ->query(fn ($query) => $query),
                SelectFilter::make('status')
                    ->label(__('website.translation_review.fields.status'))
                    // Los mismos nombres que la columna: el filtro no debe hablar el
                    // vocabulario interno si la tabla ya no lo hace.
                    ->options([
                        TranslationState::STATUS_MISSING => self::human('website.translation_review.statuses', TranslationState::STATUS_MISSING),
                        TranslationState::STATUS_MACHINE => self::human('website.translation_review.statuses', TranslationState::STATUS_MACHINE),
                        TranslationState::STATUS_STALE => self::human('website.translation_review.statuses', TranslationState::STATUS_STALE),
                        TranslationState::STATUS_NEEDS_REVIEW => self::human('website.translation_review.statuses', TranslationState::STATUS_NEEDS_REVIEW),
                        TranslationState::STATUS_REVIEWED => self::human('website.translation_review.statuses', TranslationState::STATUS_REVIEWED),
                        TranslationState::STATUS_PUBLISHED => self::human('website.translation_review.statuses', TranslationState::STATUS_PUBLISHED),
                        TranslationState::STATUS_FAILED => self::human('website.translation_review.statuses', TranslationState::STATUS_FAILED),
                    ]),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label(__('website.translation_review.actions.edit'))
                    ->icon('heroicon-m-pencil-square')
                    ->form(fn (TranslationState $record): array => [
                        Textarea::make('value')
                            ->label(__('website.translation_review.actions.edit_value', ['locale' => $record->locale]))
                            ->required()
                            ->default(fn (): ?string => $this->currentTranslation($record))
                            ->rows(4),
                    ])
                    ->action(function (array $data, TranslationState $record): void {
                        $this->applyEdit($record, (string) $data['value']);
                    }),
                Action::make('approve')
                    ->label(__('website.translation_review.actions.approve'))
                    ->icon('heroicon-m-check-circle')
                    ->color('info')
                    ->requiresConfirmation()
                    ->visible(fn (TranslationState $record): bool => $record->status !== TranslationState::STATUS_REVIEWED
                        && $record->status !== TranslationState::STATUS_PUBLISHED
                        && $this->hasTranslationValue($record))
                    ->action(fn (TranslationState $record) => $this->applyTransition($record, TranslationState::STATUS_REVIEWED)),
                Action::make('publish')
                    ->label(__('website.translation_review.actions.publish'))
                    ->icon('heroicon-m-paper-airplane')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (TranslationState $record): bool => $record->status === TranslationState::STATUS_REVIEWED
                        && $this->hasTranslationValue($record))
                    ->action(fn (TranslationState $record) => $this->applyTransition($record, TranslationState::STATUS_PUBLISHED)),
                Action::make('retranslate')
                    ->label(__('website.translation_review.actions.retranslate'))
                    ->icon('heroicon-m-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription(__('website.translation_review.actions.retranslate_confirm'))
                    ->visible(fn (TranslationState $record): bool => filled($record->translatable))
                    ->action(fn (TranslationState $record) => $this->applyRetranslate($record)),
            ]);
    }

    /**
     * The current human-facing value of the translation this row tracks.
     */
    private function currentTranslation(TranslationState $record): ?string
    {
        $model = $record->translatable;

        if ($model === null || ! method_exists($model, 'getTranslation')) {
            return null;
        }

        return $model->getTranslation($record->attribute, $record->locale, false);
    }

    /**
     * CLA-780 S3: an empty (null / '' / whitespace) value can never be approved or
     * published — a `failed` or `missing` row has nothing to approve.
     */
    private function hasTranslationValue(TranslationState $record, ?Model $model = null): bool
    {
        $value = $model !== null && method_exists($model, 'getTranslation')
            ? $model->getTranslation($record->attribute, $record->locale, false)
            : $this->currentTranslation($record);

        // Any visible character counts; separators (incl. U+00A0) and invisible format
        // characters (e.g. U+200B) alone make the value empty.
        return is_string($value) && preg_match('/[^\p{Z}\p{C}\s]/u', $value) === 1;
    }

    /**
     * CLA-780 S2: the locale whose text the job translates from. In order: the recorded
     * source locale, the site's default locale, the app fallback locale — the first one
     * whose slot actually holds text. Null when none does: the job would skip silently.
     */
    private function resolveSourceLocale(TranslationState $record, Model $model): ?string
    {
        $siteDefault = filled($model->getAttribute('site_id'))
            ? Site::query()->withoutGlobalScopes()->whereKey($model->getAttribute('site_id'))->value('default_locale')
            : null;

        foreach (array_unique(array_filter([$record->source_locale, $siteDefault, (string) config('app.fallback_locale')])) as $locale) {
            $text = method_exists($model, 'getTranslation') ? $model->getTranslation($record->attribute, $locale, false) : null;

            if (is_string($text) && preg_match('/[^\p{Z}\p{C}\s]/u', $text) === 1) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * EDIT: a human-typed value replaces the machine value. Recorded as
     * `machine` (unapproved) — approving is always a separate, deliberate
     * action (G5 discipline: authoring and approval never collapse into
     * one implicit step).
     */
    private function applyEdit(TranslationState $record, string $value): void
    {
        $model = $record->translatable()->withoutGlobalScope('site')->first();

        if ($model === null) {
            // Already gone (soft or hard deleted) before the edit: say so, record nothing.
            Notification::make()
                ->title(__('website.translation_review.notifications.row_gone'))
                ->danger()
                ->send();

            return;
        }

        if (! method_exists($model, 'setTranslation')) {
            return;
        }

        // CLA-780 S5: only this locale key, merged under a row lock — never a whole-model
        // save that would overwrite what another editor or the AI wrote meanwhile.
        $result = LockedTranslationWriter::write($model, [$record->attribute => [$record->locale => $value]]);

        if (! $result->found) {
            // Deleted (soft or hard) since the table loaded: nothing was written, so there is
            // nothing to record or audit.
            Notification::make()
                ->title(__('website.translation_review.notifications.row_gone'))
                ->danger()
                ->send();

            return;
        }

        app(TranslationStateService::class)->recordState(
            $model,
            $record->attribute,
            $record->locale,
            TranslationState::STATUS_MACHINE,
            $record->source_locale,
        );

        $this->audit($record, $record->status, TranslationState::STATUS_MACHINE, 'edited');
    }

    /**
     * APPROVE / PUBLISH — the only two paths to an approved status.
     */
    private function applyTransition(TranslationState $record, string $to): void
    {
        $model = $record->translatable()->withoutGlobalScope('site')->first();

        if ($model === null) {
            return; // the tracked entity was deleted — nothing left to review
        }

        // Server-side twin of the ->visible() rule: a forged Livewire call must not
        // approve/publish an empty value.
        if (! $this->hasTranslationValue($record, $model)) {
            Notification::make()
                ->title(__('website.translation_review.notifications.empty_value'))
                ->danger()
                ->send();

            return;
        }

        $from = $record->status;

        app(TranslationStateService::class)->recordState(
            $model,
            $record->attribute,
            $record->locale,
            $to,
        );

        $this->audit($record, $from, $to, $to === TranslationState::STATUS_PUBLISHED ? 'published' : 'approved');
    }

    /**
     * RETRANSLATE — the explicit override that lets the AI replace even an
     * approved value (G5: only this deliberate human action may do so).
     * Marks the row stale and requeues the job; the result lands as
     * `machine` (never published) and needs approval again.
     */
    private function applyRetranslate(TranslationState $record): void
    {
        $model = $record->translatable()->withoutGlobalScope('site')->first();

        if ($model === null) {
            return;
        }

        // CLA-780 S2: the content's own language, never the reviewer's panel locale,
        // and only a slot that holds text — otherwise refuse before marking anything stale.
        $sourceLocale = $this->resolveSourceLocale($record, $model);

        if ($sourceLocale === null) {
            Notification::make()
                ->title(__('website.translation_review.notifications.no_source_text'))
                ->danger()
                ->send();

            return;
        }

        app(TranslationStateService::class)->recordState(
            $model,
            $record->attribute,
            $record->locale,
            TranslationState::STATUS_STALE,
            $sourceLocale,
        );

        // Always include the record's own attribute, even for models without
        // getAiTranslatableAttributes().
        $attributes = method_exists($model, 'getAiTranslatableAttributes')
            ? $model->getAiTranslatableAttributes()
            : [];
        $attributes = array_values(array_unique([...$attributes, $record->attribute]));

        TranslateModelAttributesJob::dispatch(
            get_class($model),
            $model->getKey(),
            $attributes,
            $sourceLocale,
        );

        $this->audit($record, $record->status, TranslationState::STATUS_STALE, 'retranslate_queued');
    }

    private function audit(TranslationState $record, string $from, string $to, string $event): void
    {
        activity('translation_review')->causedBy(auth()->user())
            ->performedOn($record)
            ->withProperties([
                'translatable' => $record->translatable_type.'#'.$record->translatable_id,
                'attribute' => $record->attribute,
                'locale' => $record->locale,
                'from' => $from,
                'to' => $to,
                'event' => $event,
            ])
            // El nombre va en el helper, no aquí: `log()` recibe la **descripción**, así
            // que pasarle el nombre archivaba cada entrada bajo «default» — se leía como
            // una auditoría, pero no se podía filtrar por evento. La descripción dice qué
            // pasó ('approved', 'published', 'edited', 'retranslate_queued').
            ->log($event);

        Notification::make()
            ->title(__('website.translation_review.notifications.updated'))
            ->success()
            ->send();
    }
}
