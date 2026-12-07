<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Website\Resources;

use App\Filament\Clusters\Website\Resources\AnnouncementResource\Pages;
use App\Filament\Clusters\Website\WebsiteAccess;
use App\Filament\Clusters\Website\WebsiteCluster;
use App\Filament\Clusters\Website\WebsiteNavigationBadges;
use App\Filament\Clusters\Website\WebsiteNavigationGroups;
use App\Filament\Concerns\ScopedToPanelSite;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Website\Models\Announcement;
use Modules\Website\Rules\AnnouncementCtaUrl;

/**
 * F3/CLA-469 of the multi-organization program — docs/ai/adr-multi-organization.md.
 *
 * A real CRUD list — unlike the site settings pages' fixed key/value slots, an
 * announcement is genuinely list-shaped content (multiple, dated, with a
 * lifecycle). Still hardcoded to Claesen's site (see
 * ProjectResource::categoryOptions()'s identical rationale) until Bertels
 * has its own panel/resources (F3/F4).
 */
class AnnouncementResource extends Resource
{
    use ScopedToPanelSite {
        canAccess as scopedToPanelSiteCanAccess;
    }

    /** CLA-734: the panel site check of ScopedToPanelSite, and never the technician role (WebsiteAccess). */
    public static function canAccess(): bool
    {
        return static::scopedToPanelSiteCanAccess() && WebsiteAccess::allowsCurrentUser();
    }

    public static function getNavigationGroup(): ?string
    {
        return WebsiteNavigationGroups::label(WebsiteNavigationGroups::CONTENT);
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    /** Cambios sin publicar de los avisos. */
    public static function getNavigationBadge(): ?string
    {
        $pending = WebsiteNavigationBadges::forSubjectType(Announcement::class);

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    protected static ?string $model = Announcement::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $cluster = WebsiteCluster::class;

    public static function getNavigationLabel(): string
    {
        return __('website.announcements.plural_label');
    }

    public static function getModelLabel(): string
    {
        return __('website.announcements.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('website.announcements.plural_label');
    }

    // Same limits as ProjectResource (its constants are private).
    private const MEDIA_MAX_SIZE_KB = 10240;

    private const MEDIA_MAX_DIMENSION_PX = 8000;

    private static function isModal(Get $get): bool
    {
        return $get('type') === Announcement::TYPE_MODAL;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make(__('website.announcements.sections.content'))
                ->schema([
                    Select::make('type')
                        ->label(__('website.announcements.fields.type'))
                        ->options(self::typeOptions())
                        ->required()
                        ->default(Announcement::TYPE_BAR)
                        ->native(false)
                        ->live()
                        ->helperText(__('website.announcements.type_helper')),
                    TextInput::make('title')
                        ->label(__('website.announcements.fields.title'))
                        ->maxLength(160)
                        ->visible(fn (Get $get): bool => self::isModal($get))
                        ->required(fn (Get $get): bool => $get('type') === Announcement::TYPE_MODAL)
                        ->helperText(__('website.announcements.title_helper')),
                    RichEditor::make('message')
                        ->required()
                        ->toolbarButtons(['bold', 'italic', 'bulletList', 'orderedList', 'link', 'undo', 'redo'])
                        ->helperText(__('website.announcements.message_helper'))
                        ->columnSpanFull(),
                ]),
            Section::make(__('website.announcements.sections.modal'))
                ->visible(fn (Get $get): bool => self::isModal($get))
                ->schema([
                    SpatieMediaLibraryFileUpload::make('image')
                        ->label(__('website.announcements.fields.image'))
                        ->collection(Announcement::IMAGE_COLLECTION)
                        ->conversion('thumb')
                        ->image()
                        ->imagePreviewHeight('200')
                        ->maxFiles(1)
                        ->maxSize(self::MEDIA_MAX_SIZE_KB)
                        ->acceptedFileTypes(Announcement::MEDIA_MIME_TYPES)
                        ->rules(['dimensions:max_width='.self::MEDIA_MAX_DIMENSION_PX.',max_height='.self::MEDIA_MAX_DIMENSION_PX])
                        ->helperText(__('website.announcements.image_helper')),
                    TextInput::make('trigger_scroll')
                        ->label(__('website.announcements.fields.trigger_scroll'))
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->maxValue(100)
                        ->default(40)
                        ->helperText(__('website.announcements.trigger_scroll_helper')),
                ]),
            Section::make(__('website.announcements.sections.cta'))
                ->schema([
                    TextInput::make('cta_label')
                        ->label(__('website.announcements.fields.cta_label'))
                        ->maxLength(80)
                        ->requiredWith('cta_url')
                        ->helperText(__('website.announcements.cta_label_helper')),
                    TextInput::make('cta_url')
                        ->label(__('website.announcements.fields.cta_url'))
                        ->maxLength(2048)
                        ->requiredWith('cta_label')
                        ->rule(new AnnouncementCtaUrl)
                        ->helperText(__('website.announcements.cta_url_helper')),
                    Toggle::make('cta_new_tab')
                        ->label(__('website.announcements.fields.cta_new_tab'))
                        ->default(false)
                        ->helperText(__('website.announcements.cta_new_tab_helper')),
                ])->columns(2),
            Section::make(__('website.announcements.sections.translation'))
                ->schema([
                    Select::make('translation_mode')
                        ->label(__('website.announcements.fields.translation_mode'))
                        ->options([
                            Announcement::TRANSLATION_MODE_AUTO => __('website.announcements.translation_modes.auto'),
                            Announcement::TRANSLATION_MODE_REVIEW => __('website.announcements.translation_modes.review'),
                        ])
                        ->required()
                        ->default(Announcement::TRANSLATION_MODE_AUTO)
                        ->native(false)
                        ->helperText(__('website.announcements.translation_mode_helper')),
                ]),
            Section::make(__('website.announcements.sections.schedule'))
                ->schema([
                    DateTimePicker::make('starts_at')
                        ->native(false)
                        ->helperText(__('website.announcements.starts_at_helper')),
                    DateTimePicker::make('ends_at')
                        ->native(false)
                        ->helperText(__('website.announcements.ends_at_helper')),
                    Select::make('status')
                        ->options([
                            Announcement::STATUS_DRAFT => __('website.announcements.status.draft'),
                            Announcement::STATUS_PUBLISHED => __('website.announcements.status.published'),
                            Announcement::STATUS_ARCHIVED => __('website.announcements.status.archived'),
                        ])
                        ->required()
                        ->default(Announcement::STATUS_DRAFT)
                        ->native(false),
                    Toggle::make('dismissible')
                        ->label(__('website.announcements.fields.dismissible'))
                        ->default(true)
                        ->helperText(__('website.announcements.dismissible_helper')),
                    TextInput::make('priority')
                        ->label(__('website.announcements.fields.priority'))
                        ->numeric()
                        ->integer()
                        ->default(0)
                        ->helperText(__('website.announcements.priority_helper')),
                ])->columns(2),
        ]);
    }

    /** @return array<string, string> */
    private static function typeOptions(): array
    {
        return [
            Announcement::TYPE_BAR => __('website.announcements.types.bar'),
            Announcement::TYPE_MODAL => __('website.announcements.types.modal'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('type')->badge()
                    ->formatStateUsing(fn (string $state): string => self::typeOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => $state === Announcement::TYPE_MODAL ? 'info' : 'gray'),
                Tables\Columns\TextColumn::make('message')->formatStateUsing(fn (?string $state): string => trim(strip_tags((string) $state)))->limit(60)->wrap(),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    Announcement::STATUS_PUBLISHED => 'success',
                    Announcement::STATUS_ARCHIVED => 'gray',
                    default => 'warning',
                }),
                Tables\Columns\TextColumn::make('starts_at')->dateTime()->placeholder('—')->sortable(),
                Tables\Columns\TextColumn::make('ends_at')->dateTime()->placeholder('—')->sortable(),
                Tables\Columns\TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(self::typeOptions()),
                Tables\Filters\SelectFilter::make('status')->options([
                    Announcement::STATUS_DRAFT => __('website.announcements.status.draft'),
                    Announcement::STATUS_PUBLISHED => __('website.announcements.status.published'),
                    Announcement::STATUS_ARCHIVED => __('website.announcements.status.archived'),
                ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAnnouncements::route('/'),
            'create' => Pages\CreateAnnouncement::route('/create'),
            'edit' => Pages\EditAnnouncement::route('/{record}/edit'),
        ];
    }
}
