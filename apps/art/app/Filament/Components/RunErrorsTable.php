<?php

namespace Metafori\Art\Filament\Components;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Models\ArtworkImportRun;
use Metafori\Art\Models\ArtworkImportRunError;

class RunErrorsTable extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use WithoutUrlPagination;

    public ?ArtworkImportRun $record = null;

    public function mount(?ArtworkImportRun $record = null): void
    {
        $this->record = $record;
    }

    public function table(Table $table): Table
    {
        return $table
            ->poll(fn (): ?string => \in_array($this->record?->status, [ArtworkImportRunStatus::Queued, ArtworkImportRunStatus::Running], true) ? '2s' : null)
            ->query($this->record ? $this->record->errors()->getQuery() : ArtworkImportRunError::query()->whereRaw('1 = 0'))
            ->defaultSort('row', 'asc')
            ->columns([
                TextColumn::make('row')
                    ->label(__('art::ui.fields.row_number'))
                    ->formatStateUsing(fn (?int $state): string => $state ? "#{$state}" : '-')
                    ->sortable(),
                TextColumn::make('identifier')
                    ->label(__('art::ui.fields.identifier'))
                    ->searchable()
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('message')
                    ->label(__('art::ui.fields.error'))
                    ->wrap()
                    ->color('danger'),
            ])
            ->defaultPaginationPageOption(10)
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('art::ui.pagination.empty'));
    }

    public function render(): View
    {
        return view('art::filament.components.run-errors-table');
    }
}
