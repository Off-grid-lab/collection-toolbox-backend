<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports\Pages;

use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Metafori\Art\Contracts\ArtworkImporter;
use Metafori\Art\Filament\Resources\ArtworkImports\ArtworkImportResource;
use Metafori\Art\Filament\Resources\ArtworkImports\Schemas\ArtworkImportForm;
use Metafori\Art\Jobs\ProcessArtworkImportRunJob;
use Metafori\Art\Models\ArtworkImport;
use Throwable;

class CreateArtworkImport extends CreateRecord
{
    use HasWizard;

    protected static string $resource = ArtworkImportResource::class;

    public ?string $detectedForFileName = null;

    protected function getSteps(): array
    {
        return [
            Step::make(__('art::ui.wizard.step1_title'))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->description(__('art::ui.wizard.step1_description'))
                ->schema([
                    Section::make(__('art::ui.sections.csv_file'))
                        ->schema([
                            FileUpload::make('path')
                                ->label(__('art::ui.fields.path'))
                                ->disk(fn (): string => config()->string('filesystems.default', 'local'))
                                ->directory('artwork-imports/runs')
                                ->storeFileNamesIn('file_name')
                                ->preventFilePathTampering()
                                ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                                ->maxSize(50 * 1024)
                                ->required()
                                ->live()
                                ->rules([
                                    fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                        if (blank($value)) {
                                            return;
                                        }

                                        try {
                                            app(ArtworkImporter::class)->validateHeaders($value);
                                        } catch (Throwable $e) {
                                            $fail($e->getMessage());
                                        }
                                    },
                                ])
                                ->afterStateUpdated(function (Get $get, Set $set): void {
                                    $this->applyMatchedSettings($get, $set);
                                }),

                            Placeholder::make('match_detection')
                                ->label(__('art::ui.sections.import'))
                                ->hidden(fn (Get $get): bool => $this->resolveOriginalFileName($get) === null)
                                ->view('art::filament.components.wizard-match-status')
                                ->viewData(fn (Get $get): array => $this->resolveMatchContext($get)),
                        ]),
                ])
                ->afterValidation(function (Get $get, Set $set): void {
                    $this->applyMatchedSettings($get, $set);
                }),

            Step::make(__('art::ui.wizard.step2_title'))
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->description(__('art::ui.wizard.step2_description'))
                ->schema([
                    Section::make(__('art::ui.sections.synchronization'))
                        ->schema([
                            Placeholder::make('settings_context')
                                ->hiddenLabel()
                                ->hidden(fn (Get $get): bool => $this->resolveOriginalFileName($get) === null)
                                ->view('art::filament.components.wizard-settings-context')
                                ->viewData(fn (Get $get): array => $this->resolveMatchContext($get)),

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
                ]),
        ];
    }

    /**
     * @return array{fileName: string, isExisting: bool}
     */
    private function resolveMatchContext(Get $get): array
    {
        $fileName = $this->resolveOriginalFileName($get);

        return [
            'fileName' => $fileName ?? '',
            'isExisting' => $fileName !== null && ArtworkImport::where('file_name', $fileName)->exists(),
        ];
    }

    private function applyMatchedSettings(Get $get, Set $set): void
    {
        $fileName = $this->resolveOriginalFileName($get);

        if ($fileName === null) {
            return;
        }

        if ($this->detectedForFileName === $fileName) {
            return;
        }

        $this->detectedForFileName = $fileName;

        $existing = ArtworkImport::where('file_name', $fileName)->first();

        if ($existing) {
            $set('storage_directory', $existing->storage_directory);
            $set('delete_missing', (bool) $existing->delete_missing);
        } else {
            $set('storage_directory', null);
            $set('delete_missing', false);
        }
    }

    private function resolveOriginalFileName(Get $get): ?string
    {
        $rawPath = $get('path');

        if (\is_array($rawPath)) {
            $rawPath = \reset($rawPath);
        }

        if ($rawPath instanceof UploadedFile) {
            return $rawPath->getClientOriginalName();
        }

        $storedFileName = $get('file_name');

        if (\is_array($storedFileName)) {
            $storedFileName = \reset($storedFileName);
        }

        if (\is_string($storedFileName) && $storedFileName !== '') {
            return $storedFileName;
        }

        if (\is_string($rawPath) && $rawPath !== '') {
            return \pathinfo($rawPath, PATHINFO_BASENAME);
        }

        return null;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $path = $data['path'];

        if (\is_array($path)) {
            $path = \reset($path);
        }

        $rawFileName = $data['file_name'] ?? null;

        if (\is_array($rawFileName)) {
            $rawFileName = \reset($rawFileName);
        }

        $storedPath = null;

        if ($path instanceof UploadedFile) {
            $rawFileName = $path->getClientOriginalName() ?: $rawFileName;
            $path = $path->store('artwork-imports/runs');

            if ($path === false) {
                throw ValidationException::withMessages([
                    'data.path' => __('art::ui.validation.import_file_store_failed'),
                    'path' => __('art::ui.validation.import_file_store_failed'),
                ]);
            }

            $storedPath = $path;
        } elseif (\is_string($path) && \str_starts_with($path, 'artwork-imports/runs/')) {
            $storedPath = $path;
        }

        $fileName = \is_string($rawFileName) && $rawFileName !== ''
            ? $rawFileName
            : \pathinfo((string) $path, PATHINFO_BASENAME);

        $importer = app(ArtworkImporter::class);

        try {
            $run = $importer->createRun(
                path: (string) $path,
                originalFileName: $fileName,
                deleteMissing: (bool) ($data['delete_missing'] ?? false),
                storageDirectory: $data['storage_directory'] ?? null,
            );
        } catch (Throwable $e) {
            ArtworkImportForm::deleteUnownedStoredFile($storedPath);

            throw ValidationException::withMessages([
                'data.path' => $e->getMessage(),
                'path' => $e->getMessage(),
            ]);
        }

        ProcessArtworkImportRunJob::dispatch($run)->afterCommit();

        Notification::make()
            ->title(__('art::ui.notifications.run_queued'))
            ->body(__('art::ui.notifications.run_queued_body'))
            ->success()
            ->send();

        return $run->artworkImport;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}
