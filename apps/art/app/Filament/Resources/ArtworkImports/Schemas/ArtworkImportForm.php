<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports\Schemas;

use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Metafori\Art\Contracts\ArtworkImporter;
use Metafori\Art\Jobs\ProcessArtworkImportRunJob;
use Metafori\Art\Models\ArtworkImport;
use Metafori\Art\Models\ArtworkImportRun;
use Throwable;

class ArtworkImportForm
{
    public static function editAction(): EditAction
    {
        return EditAction::make()
            ->using(fn (ArtworkImport $record, array $data): ArtworkImport => static::handleUpdate($record, $data));
    }

    public static function handleUpdate(ArtworkImport $record, array $data): ArtworkImport
    {
        $path = $data['path'] ?? null;

        if (\is_array($path)) {
            $path = \count($path) > 0 ? \reset($path) : null;
        }

        if (blank($path)) {
            $path = null;
        }

        $rawUploadedName = $data['uploaded_file_name'] ?? $data['file_name'] ?? null;

        if (\is_array($rawUploadedName)) {
            $rawUploadedName = \reset($rawUploadedName);
        }

        $storedPath = null;

        if ($path instanceof UploadedFile) {
            $rawUploadedName = $path->getClientOriginalName() ?: $rawUploadedName;
            $path = $path->store('artwork-imports/runs');

            if ($path === false) {
                throw ValidationException::withMessages([
                    'path' => __('art::ui.validation.import_file_store_failed'),
                ]);
            }

            $storedPath = $path;
        } elseif (\is_string($path) && \str_starts_with($path, 'artwork-imports/runs/')) {
            $storedPath = $path;
        }

        $fileName = \is_string($rawUploadedName) && $rawUploadedName !== ''
            ? $rawUploadedName
            : ($record->file_name ?: ($path ? \pathinfo((string) $path, PATHINFO_BASENAME) : 'import.csv'));

        if ($fileName !== $record->file_name && ArtworkImport::query()->where('file_name', $fileName)->where('id', '!=', $record->getKey())->exists()) {
            self::deleteUnownedStoredFile($storedPath);

            throw ValidationException::withMessages([
                'path' => __('art::ui.validation.import_file_name_already_exists', ['filename' => $fileName]),
            ]);
        }

        $settings = [
            'file_name' => $fileName,
            'storage_directory' => \array_key_exists('storage_directory', $data) ? $data['storage_directory'] : $record->storage_directory,
            'delete_missing' => \array_key_exists('delete_missing', $data) ? (bool) $data['delete_missing'] : (bool) $record->delete_missing,
        ];

        if ($path) {
            $importer = app(ArtworkImporter::class);

            try {
                $run = $importer->createRun(
                    path: (string) $path,
                    originalFileName: $fileName,
                    deleteMissing: $settings['delete_missing'],
                    import: $record,
                    storageDirectory: $settings['storage_directory'],
                );

                ProcessArtworkImportRunJob::dispatch($run)->afterCommit();

                Notification::make()
                    ->title(__('art::ui.notifications.run_queued'))
                    ->body(__('art::ui.notifications.run_queued_body'))
                    ->success()
                    ->send();
            } catch (Throwable $e) {
                self::deleteUnownedStoredFile($storedPath);

                throw ValidationException::withMessages([
                    'path' => $e->getMessage(),
                ]);
            }
        }

        if (! $path) {
            $record->update($settings);
        }

        return $record;
    }

    public static function deleteUnownedStoredFile(?string $storedPath): void
    {
        if ($storedPath === null) {
            return;
        }

        $disk = config()->string('filesystems.default', 'local');

        if (ArtworkImportRun::query()->where('disk', $disk)->where('path', $storedPath)->exists()) {
            return;
        }

        Storage::disk($disk)->delete($storedPath);
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('art::ui.sections.import'))
                    ->schema([
                        FileUpload::make('path')
                            ->label(__('art::ui.fields.path'))
                            ->disk(fn (): string => config()->string('filesystems.default', 'local'))
                            ->directory('artwork-imports/runs')
                            ->storeFileNamesIn('uploaded_file_name')
                            ->preventFilePathTampering()
                            ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                            ->maxSize(50 * 1024)
                            ->nullable()
                            ->rules([
                                fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                    if (blank($value)) {
                                        return;
                                    }

                                    try {
                                        app(ArtworkImporter::class)->validateHeaders($value);
                                    } catch (Throwable $e) {
                                        $fail($e->getMessage());

                                        return;
                                    }

                                    $fileName = null;
                                    if ($value instanceof UploadedFile) {
                                        $fileName = $value->getClientOriginalName();
                                    } elseif (\is_string($value)) {
                                        $fileName = \pathinfo($value, PATHINFO_BASENAME);
                                    }

                                    if ($fileName && $record instanceof ArtworkImport && $fileName !== $record->file_name && ArtworkImport::query()->where('file_name', $fileName)->where('id', '!=', $record->getKey())->exists()) {
                                        $fail(__('art::ui.validation.import_file_name_already_exists', ['filename' => $fileName]));
                                    }
                                },
                            ]),
                    ]),
                Section::make(__('art::ui.sections.synchronization'))
                    ->schema([
                        Select::make('storage_directory')
                            ->label(__('art::ui.fields.storage_directory'))
                            ->helperText(__('art::ui.helpers.storage_directory'))
                            ->options(fn (): array => ArtworkImport::getStorageDirectoryOptions())
                            ->searchable()
                            ->nullable(),
                        Toggle::make('delete_missing')
                            ->label(__('art::ui.fields.delete_missing'))
                            ->helperText(__('art::ui.helpers.delete_missing'))
                            ->default(false),
                    ]),
            ]);
    }
}
