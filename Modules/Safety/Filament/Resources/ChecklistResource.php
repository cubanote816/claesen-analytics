<?php

namespace Modules\Safety\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\EditAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Modules\Safety\Filament\Resources\ChecklistResource\Pages;
use Modules\Safety\Models\Checklist;

class ChecklistResource extends Resource
{
    protected static ?string $model = Checklist::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-check';

    // CLA-581: see Performance\ProjectResource — same reasoning, exclude technician from the default-allow.
    public static function canAccess(): bool
    {
        return ! (auth()->user()?->hasRole('technician') ?? false);
    }

    public static function getNavigationLabel(): string
    {
        return __('safety::checklists.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('safety::checklists.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('safety::checklists.plural_model_label');
    }

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.safety_vca');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('safety::checklists.sections.general'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('safety::checklists.fields.name'))
                            ->required()
                            ->maxLength(255),
                        \Filament\Forms\Components\Select::make('type')
                            ->label(__('safety::checklists.fields.type'))
                            ->options([
                                'inspection' => __('safety::checklists.types.inspection'),
                                'incident' => __('safety::checklists.types.incident'),
                            ])
                            ->required()
                            ->default('inspection'),
                        Toggle::make('is_active')
                            ->label(__('safety::checklists.fields.is_active'))
                            ->default(true),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make(__('safety::checklists.sections.questions'))
                    ->headerActions([
                        \Filament\Actions\Action::make('add_question_header')
                            ->label(__('safety::checklists.actions.add_question'))
                            ->icon('heroicon-o-plus')
                            ->color('primary')
                            ->action(function ($set, $get) {
                                $questions = $get('questions') ?? [];
                                $questions[] = [
                                    'text_nl' => '',
                                    'order' => count($questions),
                                ];
                                $set('questions', $questions);
                            }),
                    ])
                    ->schema([
                        Repeater::make('questions')
                            ->relationship()
                            ->label(__('safety::checklists.plural_model_label'))
                            ->schema([
                                Textarea::make('text_nl')
                                    ->label(__('safety::checklists.fields.question_nl'))
                                    ->required()
                                    ->rows(2)
                                    ->columnSpanFull(),
                                Section::make(__('safety::checklists.sections.allowed_answers'))
                                    ->description(__('safety::checklists.sections.allowed_answers_hint'))
                                    ->schema([
                                        Toggle::make('allow_yes')
                                            ->label(__('safety::checklists.fields.allow_yes'))
                                            ->default(true)
                                            ->inline(false)
                                            ->rules([
                                                fn (Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get) {
                                                    if (!$value && !$get('allow_no') && !$get('allow_na')) {
                                                        $fail(__('safety::checklists.validation.at_least_one_answer'));
                                                    }
                                                },
                                            ]),
                                        Toggle::make('allow_no')
                                            ->label(__('safety::checklists.fields.allow_no'))
                                            ->default(true)
                                            ->inline(false)
                                            ->rules([
                                                fn (Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get) {
                                                    if (!$value && !$get('allow_yes') && !$get('allow_na')) {
                                                        $fail(__('safety::checklists.validation.at_least_one_answer'));
                                                    }
                                                },
                                            ]),
                                        Toggle::make('allow_na')
                                            ->label(__('safety::checklists.fields.allow_na'))
                                            ->default(true)
                                            ->inline(false)
                                            ->rules([
                                                fn (Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get) {
                                                    if (!$value && !$get('allow_yes') && !$get('allow_no')) {
                                                        $fail(__('safety::checklists.validation.at_least_one_answer'));
                                                    }
                                                },
                                            ]),
                                    ])
                                    ->columns(3)
                                    ->compact()
                                    ->columnSpanFull(),
                                TextInput::make('order')
                                    ->label(__('safety::checklists.fields.order'))
                                    ->numeric()
                                    ->default(0)
                                    ->hidden(),
                            ])
                            ->orderColumn('order')
                            ->addActionLabel(__('safety::checklists.actions.add_question'))
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['text_nl'] ?? null)
                            ->grid(3) // Gallery format
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('safety::checklists.fields.name'))
                    ->searchable(),
                Tables\Columns\TextColumn::make('type')
                    ->label(__('safety::checklists.fields.type_column'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'inspection' => __('safety::checklists.types.inspection'),
                        'incident' => __('safety::checklists.types.incident'),
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'inspection' => 'success',
                        'incident' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('is_active')
                    ->label(__('safety::checklists.fields.is_active'))
                    ->boolean(),
                Tables\Columns\TextColumn::make('questions_count')
                    ->counts('questions')
                    ->label(__('safety::checklists.fields.questions_count')),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('safety::checklists.fields.created_at'))
                    ->dateTime('d-m-Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('safety::checklists.fields.updated_at'))
                    ->dateTime('d-m-Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->actions([
                EditAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChecklists::route('/'),
            'create' => Pages\CreateChecklist::route('/create'),
            'edit' => Pages\EditChecklist::route('/{record}/edit'),
        ];
    }
}
