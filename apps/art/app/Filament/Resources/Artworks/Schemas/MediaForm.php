<?php

namespace Metafori\Art\Filament\Resources\Artworks\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Metafori\Art\Models\Media;

class MediaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Image::make(
                    fn (?Model $record): ?string => $record instanceof Media
                        ? $record->getAdminWebUrl()
                        : null,
                    fn (?Model $record): string => $record instanceof Media ? ($record->name ?? 'Preview') : 'Preview',
                )
                    ->imageHeight('16rem')
                    ->alignCenter()
                    ->columnSpanFull()
                    ->visible(fn (?Model $record): bool => $record instanceof Media && $record->getAdminWebUrl() !== null)
                    ->extraAttributes([
                        'class' => 'rounded-xl object-contain border border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/50 shadow-xs',
                    ]),
                TextInput::make('name')
                    ->label(__('art::ui.fields.name'))
                    ->required()
                    ->columnSpanFull(),
                TextInput::make('file_name')
                    ->label(__('art::ui.fields.file_name'))
                    ->disabled()
                    ->columnSpanFull(),
            ])
            ->columns(1);
    }
}
