<?php

namespace Metafori\Art\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use Metafori\Core\Enums\Concerns\HasTranslatedLabel;

enum ArtworkImportRunStatus: string implements HasColor, HasLabel
{
    use HasTranslatedLabel;

    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case CompletedWithErrors = 'completed_with_errors';
    case Failed = 'failed';

    public function getColor(): string
    {
        return match ($this) {
            self::Queued => 'warning',
            self::Running => 'primary',
            self::Completed => 'success',
            self::CompletedWithErrors => 'warning',
            self::Failed => 'danger',
        };
    }
}
