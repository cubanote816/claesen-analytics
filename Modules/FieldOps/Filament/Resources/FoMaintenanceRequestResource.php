<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Resources;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Filament\Resources\MaintenanceRequests\Pages\ListMaintenanceRequests;
use Modules\FieldOps\Filament\Resources\MaintenanceRequests\Pages\ViewMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceRequestMessage;

class FoMaintenanceRequestResource extends Resource
{
    protected static ?string $model = FoMaintenanceRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?int $navigationSort = 7;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.field_operations');
    }

    public static function getNavigationLabel(): string
    {
        return __('fieldops::resource.maintenance_requests.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('fieldops::resource.maintenance_requests.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('fieldops::resource.maintenance_requests.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('fieldops::resource.maintenance_requests.sections.request'))->schema([
                Textarea::make('description')->disabled()->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('fieldops::resource.maintenance_requests.sections.context'))->schema([
                TextEntry::make('client.name')->label(fn (): string => __('fieldops::resource.maintenance_requests.fields.client')),
                TextEntry::make('status')->badge(),
                TextEntry::make('category')->placeholder('—'),
                TextEntry::make('impact')->placeholder('—'),
                TextEntry::make('maintainable_type')
                    ->label(fn (): string => __('fieldops::resource.maintenance_requests.fields.asset'))
                    ->formatStateUsing(fn ($state, FoMaintenanceRequest $record): string => class_basename($state).' #'.$record->maintainable_id),
                TextEntry::make('description')->columnSpanFull(),
                TextEntry::make('installation_snapshot')->columnSpanFull(),
            ])->columns(2),
            Section::make(__('fieldops::resource.maintenance_requests.sections.public_conversation'))->schema([
                TextEntry::make('public_timeline')
                    ->hiddenLabel()
                    ->state(fn (FoMaintenanceRequest $record): string => self::timeline($record, FoMaintenanceRequestMessage::VISIBILITY_PUBLIC))
                    ->markdown()
                    ->columnSpanFull(),
            ]),
            Section::make(__('fieldops::resource.maintenance_requests.sections.internal_notes'))->schema([
                TextEntry::make('internal_timeline')
                    ->hiddenLabel()
                    ->state(fn (FoMaintenanceRequest $record): string => self::timeline($record, FoMaintenanceRequestMessage::VISIBILITY_INTERNAL))
                    ->markdown()
                    ->columnSpanFull(),
            ]),
            Section::make(__('fieldops::resource.maintenance_requests.sections.attachments'))->schema([
                TextEntry::make('attachment_names')
                    ->hiddenLabel()
                    ->state(fn (FoMaintenanceRequest $record): string => $record->getMedia('attachments')
                        ->map(fn ($media): string => '- '.e($media->file_name).' ('.$media->human_readable_size.')')
                        ->implode("\n") ?: __('fieldops::resource.maintenance_requests.empty.no_attachments')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label(fn (): string => __('fieldops::resource.maintenance_requests.fields.number'))->sortable(),
            TextColumn::make('status')->badge()->sortable(),
            TextColumn::make('client.name')->label(fn (): string => __('fieldops::resource.maintenance_requests.fields.client'))->searchable(),
            TextColumn::make('maintainable_type')
                ->label(fn (): string => __('fieldops::resource.maintenance_requests.fields.asset'))
                ->formatStateUsing(fn ($state, FoMaintenanceRequest $record): string => class_basename($state).' #'.$record->maintainable_id),
            TextColumn::make('impact')->placeholder('—'),
            TextColumn::make('created_at')->dateTime()->sortable(),
        ])->filters([
            SelectFilter::make('status')->options(self::statusOptions()),
        ])->recordActions([
            ViewAction::make(),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMaintenanceRequests::route('/'),
            'view' => ViewMaintenanceRequest::route('/{record}'),
        ];
    }

    public static function statusOptions(): array
    {
        return collect(MaintenanceRequestStatus::cases())
            ->mapWithKeys(fn ($status): array => [
                $status->value => $status->getLabel(),
            ])->all();
    }

    private static function timeline(FoMaintenanceRequest $record, string $visibility): string
    {
        return $record->messages()
            ->with('user')
            ->where('visibility', $visibility)
            ->get()
            ->map(function ($message): string {
                $author = $message->user?->name ?? __('fieldops::resource.maintenance_requests.empty.system');
                $time = $message->created_at?->format('Y-m-d H:i') ?? '';

                return "**{$author} · {$time}**\n\n{$message->body}";
            })
            ->implode("\n\n---\n\n") ?: __('fieldops::resource.maintenance_requests.empty.no_messages');
    }
}
