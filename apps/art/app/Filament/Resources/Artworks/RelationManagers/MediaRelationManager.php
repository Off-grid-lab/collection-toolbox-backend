<?php

namespace Metafori\Art\Filament\Resources\Artworks\RelationManagers;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Metafori\Art\Filament\Actions\Artworks\UploadMediaAction;
use Metafori\Art\Filament\Resources\Artworks\Schemas\MediaForm;
use Metafori\Art\Models\Media;

class MediaRelationManager extends RelationManager
{
    protected static string $relationship = 'media';

    protected static bool $isLazy = false;

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedPhoto;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('art::ui.relation_managers.media.title');
    }

    public function form(Schema $schema): Schema
    {
        return MediaForm::configure($schema);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('order_column')
            ->reorderable('order_column')
            ->headerActions([
                UploadMediaAction::make('upload_media'),
            ])
            ->columns([
                ImageColumn::make('preview')
                    ->label(__('art::ui.fields.preview'))
                    ->state(fn (Media $record): ?string => $record->getAdminThumbUrl())
                    ->url(fn (Media $record): ?string => $record->getAdminWebUrl(), shouldOpenInNewTab: true)
                    ->circular(),
                TextColumn::make('name')
                    ->label(__('art::ui.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('file_name')
                    ->label(__('art::ui.fields.file_name'))
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('mime_type')
                    ->label(__('art::ui.fields.type'))
                    ->badge(),
                TextColumn::make('human_readable_size')
                    ->label(__('art::ui.fields.size')),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                DeleteBulkAction::make(),
            ]);
    }
}
