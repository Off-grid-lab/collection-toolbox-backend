<?php

namespace Metafori\Art\Filament\Actions\Artworks;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Livewire\Component;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Services\ArtworkMediaWriter;

class UploadMediaAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'upload_media';
    }

    public function setUp(): void
    {
        parent::setUp();

        $this->label(__('art::ui.actions.upload_media'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading(__('art::ui.actions.upload_media'))
            ->form([
                FileUpload::make('files')
                    ->label(__('art::ui.fields.media'))
                    ->multiple()
                    ->storeFiles(false)
                    ->extraInputAttributes([
                        'accept' => 'image/*,.jp2,.j2k,.jpf,.jpx,.jpm,.tif,.tiff',
                    ])
                    ->maxSize((int) \ceil((int) config('media-library.max_file_size', 1024 * 1024 * 500) / 1024))
                    ->rules([
                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            $supportedExtensions = \array_merge(
                                config('art.supported_extensions', ['jp2', 'tif', 'tiff', 'jpg', 'jpeg', 'png', 'webp']),
                                ['j2k', 'jpf', 'jpx', 'jpm'],
                            );

                            $fileName = $value instanceof UploadedFile
                                ? $value->getClientOriginalName()
                                : (\is_string($value) ? $value : null);

                            if ($fileName === null) {
                                return;
                            }

                            $extension = \mb_strtolower(\pathinfo($fileName, PATHINFO_EXTENSION));

                            if (! \in_array($extension, $supportedExtensions, true)) {
                                $fail(__('validation.mimes', [
                                    'attribute' => $attribute,
                                    'values' => \implode(', ', $supportedExtensions),
                                ]));
                            }
                        },
                    ])
                    ->required(),
            ])
            ->action(function (array $data, ?Artwork $record = null, ?Component $livewire = null): void {
                /** @var Artwork|null $artwork */
                $artwork = $record
                    ?? ($livewire instanceof RelationManager ? $livewire->getOwnerRecord() : null)
                    ?? (method_exists($livewire, 'getRecord') && $livewire->getRecord() instanceof Artwork ? $livewire->getRecord() : null);

                if (! $artwork) {
                    return;
                }

                $files = $data['files'] ?? [];
                $mediaWriter = app(ArtworkMediaWriter::class);

                foreach ($files as $file) {
                    if ($file instanceof UploadedFile || \is_string($file)) {
                        $mediaWriter->storeUploadedFile($artwork, $file);
                    }
                }

                Notification::make()
                    ->title(__('art::ui.notifications.media_uploaded'))
                    ->success()
                    ->send();
            });
    }
}
