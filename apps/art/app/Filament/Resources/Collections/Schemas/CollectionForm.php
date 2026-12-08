<?php

namespace Metafori\Art\Filament\Resources\Collections\Schemas;

use AbdulmajeedJamaan\FilamentTranslatableTabs\TranslatableTabs;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Metafori\Art\Models\CollectionCategory;
use Metafori\Core\Filament\Forms\Components\Select;

class CollectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Section::make(__('art::ui.sections.basic_information'))
                    ->schema([
                        Select::make('collection_category_id')
                            ->label(__('art::ui.fields.category'))
                            ->relationship('category', 'title')
                            ->getOptionLabelFromRecordUsing(fn (CollectionCategory $record): string => $record->title ?? '')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                TranslatableTabs::make()
                                    ->modifyFieldsUsing(function (Field $component, string $locale): void {
                                        if ($component->getName() === "title.{$locale}") {
                                            $component->required($locale === config('app.fallback_locale'));
                                        }
                                    })
                                    ->schema([
                                        TextInput::make('title')
                                            ->label(__('art::ui.fields.title')),
                                    ]),
                            ]),
                        TranslatableTabs::make()
                            ->modifyFieldsUsing(function (Field $component, string $locale): void {
                                if ($component->getName() === "title.{$locale}") {
                                    $component->required($locale === config('app.fallback_locale'));
                                }
                            })
                            ->schema([
                                TextInput::make('title')
                                    ->label(__('art::ui.fields.title')),
                                Textarea::make('summary')
                                    ->label(__('art::ui.fields.summary'))
                                    ->rows(3),
                                Textarea::make('description')
                                    ->label(__('art::ui.fields.description'))
                                    ->rows(5),
                                TextInput::make('author')
                                    ->label(__('art::ui.fields.author')),
                            ]),
                    ]),

                Section::make(__('art::ui.sections.publication'))
                    ->columns(2)
                    ->schema([
                        DateTimePicker::make('published_at')
                            ->label(__('art::ui.fields.published_at')),
                        Toggle::make('is_featured')
                            ->label(__('art::ui.fields.is_featured'))
                            ->default(false)
                            ->inline(false),
                    ]),
            ]);
    }
}
