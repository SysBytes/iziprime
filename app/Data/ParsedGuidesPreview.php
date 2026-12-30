<?php

declare(strict_types=1);

namespace App\Data;

final readonly class ParsedGuidesPreview
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $detectedColumns
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $originalFilename,
        public string $detectedFormat,
        public array $rows,
        public array $detectedColumns = [],
        public array $warnings = [],
    ) {}
}
