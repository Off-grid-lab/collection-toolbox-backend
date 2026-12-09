<?php

namespace Metafori\Art\Filament\Resources\Artworks\Schemas;

use AbdulmajeedJamaan\FilamentTranslatableTabs\TranslatableTabs;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Metafori\Art\Enums\AcquisitionMethod;
use Metafori\Art\Enums\MeasurementType;
use Metafori\Art\Enums\MeasurementUnit;
use Metafori\Art\Enums\Medium;
use Metafori\Art\Enums\ObjectType;
use Metafori\Art\Enums\Technique;
use Metafori\Art\Enums\WorkType;
use Metafori\Art\Models\Collection;
use Metafori\Core\Filament\Forms\Components\PersonSelect;
use Metafori\Core\Filament\Forms\Components\Select;
use Metafori\Core\Filament\Schemas\Components\FuzzyDateFieldset;

class ArtworkForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Section::make(__('art::ui.sections.basic_information'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('identifier')
                            ->label(__('art::ui.fields.identifier'))
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label(__('art::ui.fields.slug'))
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        TranslatableTabs::make()
                            ->columnSpanFull()
                            ->modifyFieldsUsing(function (Field $component, string $locale): void {
                                if ($component->getName() === "title.{$locale}") {
                                    $component->required($locale === config('app.fallback_locale'));
                                }
                            })
                            ->schema([
                                TextInput::make('title')
                                    ->label(__('art::ui.fields.title')),
                                Textarea::make('description')
                                    ->label(__('art::ui.fields.description'))
                                    ->rows(4),
                            ]),
                    ]),

                Section::make(__('art::ui.sections.authors'))
                    ->schema([
                        Repeater::make('authors')
                            ->label(__('art::ui.fields.authors'))
                            ->relationship('authors')
                            ->schema([
                                PersonSelect::make('person_id')
                                    ->label(__('art::ui.fields.person'))
                                    ->distinct()
                                    ->relationship('person')
                                    ->searchable(['given_name', 'family_name'])
                                    ->preload()
                                    ->live()
                                    ->withOptionForm()
                                    ->disabled(fn (Get $get): bool => filled($get('label')))
                                    ->saved()
                                    ->dehydrateStateUsing(fn (mixed $state, Get $get): mixed => filled($get('label')) ? null : $state)
                                    ->helperText(__('art::ui.helpers.authors.person'))
                                    ->required(fn (Get $get): bool => blank($get('label'))),
                                TextInput::make('label')
                                    ->label(__('art::ui.fields.author_label'))
                                    ->maxLength(255)
                                    ->live()
                                    ->disabled(fn (Get $get): bool => filled($get('person_id')))
                                    ->saved()
                                    ->dehydrateStateUsing(fn (mixed $state, Get $get): mixed => filled($get('person_id')) ? null : $state)
                                    ->helperText(__('art::ui.helpers.authors.label'))
                                    ->required(fn (Get $get): bool => blank($get('person_id'))),
                            ])
                            ->defaultItems(0)
                            ->reorderableWithButtons()
                            ->orderColumn('sort_order')
                            ->columns(2),
                    ]),

                Section::make(__('art::ui.sections.dating'))
                    ->schema([
                        TranslatableTabs::make()
                            ->schema([
                                TextInput::make('dating')
                                    ->label(__('art::ui.fields.dating')),
                            ]),
                        FuzzyDateFieldset::make(__('art::ui.fields.creation_date'))
                            ->name('creation_date')
                            ->rangeable(),
                    ]),

                Section::make(__('art::ui.sections.classification'))
                    ->columns(2)
                    ->schema([
                        Select::make('work_types')
                            ->label(__('art::ui.fields.work_types'))
                            ->options(WorkType::class)
                            ->multiple()
                            ->searchable()
                            ->sortedOptions(),
                        Select::make('object_types')
                            ->label(__('art::ui.fields.object_types'))
                            ->options(ObjectType::class)
                            ->multiple()
                            ->searchable()
                            ->sortedOptions(),
                        Select::make('mediums')
                            ->label(__('art::ui.fields.mediums'))
                            ->options(Medium::class)
                            ->multiple()
                            ->searchable()
                            ->sortedOptions(),
                        Select::make('techniques')
                            ->label(__('art::ui.fields.techniques'))
                            ->options(Technique::class)
                            ->multiple()
                            ->searchable()
                            ->sortedOptions(),
                    ]),

                Section::make(__('art::ui.sections.measurements'))
                    ->schema([
                        Repeater::make('measurements')
                            ->label(__('art::ui.fields.measurements'))
                            ->schema([
                                Select::make('type')
                                    ->label(__('art::ui.fields.measurement_type'))
                                    ->options(MeasurementType::class)
                                    ->required(),
                                TextInput::make('value')
                                    ->label(__('art::ui.fields.measurement_value'))
                                    ->numeric()
                                    ->required(),
                                Select::make('unit')
                                    ->label(__('art::ui.fields.measurement_unit'))
                                    ->options(MeasurementUnit::class)
                                    ->default(MeasurementUnit::Cm->value)
                                    ->required(),
                            ])
                            ->defaultItems(0)
                            ->reorderableWithButtons()
                            ->columns(3),
                        TranslatableTabs::make()
                            ->schema([
                                TextInput::make('measurement_note')
                                    ->label(__('art::ui.fields.measurement_note'))
                                    ->maxLength(255),
                            ]),
                    ]),

                Section::make(__('art::ui.sections.acquisition'))
                    ->schema([
                        Select::make('acquisition_method')
                            ->label(__('art::ui.fields.acquisition_method'))
                            ->options(AcquisitionMethod::class)
                            ->searchable()
                            ->sortedOptions(),
                        FuzzyDateFieldset::make(__('art::ui.fields.acquisition_date'))
                            ->name('acquisition_date')
                            ->rangeable(),
                    ]),

                Section::make(__('art::ui.sections.collections'))
                    ->schema([
                        Select::make('collections')
                            ->label(__('art::ui.fields.collections'))
                            ->relationship('collections', 'title')
                            ->getOptionLabelFromRecordUsing(fn (Collection $record): string => (string) $record)
                            ->multiple()
                            ->preload()
                            ->searchable(),
                    ]),
            ]);
    }
}
