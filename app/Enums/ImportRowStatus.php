<?php

declare(strict_types=1);

namespace App\Enums;

enum ImportRowStatus: string
{
    case Ready = 'ready';
    case NeedsClientConfirmation = 'needs_client_confirmation';
    case MissingClient = 'missing_client';
    case IncompleteData = 'incomplete_data';
    case DuplicateInDatabase = 'duplicate_db';
    case DuplicateInFile = 'duplicate_file';

    public function label(): string
    {
        return match ($this) {
            self::Ready => 'Lista',
            self::NeedsClientConfirmation => 'Confirmar cliente',
            self::MissingClient => 'Sin cliente',
            self::IncompleteData => 'Datos incompletos',
            self::DuplicateInDatabase => 'Duplicada en BD',
            self::DuplicateInFile => 'Duplicada en archivo',
        };
    }

    public function severity(): string
    {
        return match ($this) {
            self::Ready => 'success',
            self::NeedsClientConfirmation, self::MissingClient, self::IncompleteData => 'warning',
            self::DuplicateInDatabase, self::DuplicateInFile => 'danger',
        };
    }

    public function isDuplicate(): bool
    {
        return $this === self::DuplicateInDatabase || $this === self::DuplicateInFile;
    }

    public function requiresAttention(): bool
    {
        return $this !== self::Ready;
    }
}
