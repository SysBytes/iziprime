<?php

declare(strict_types=1);

namespace App\Services\Imports;

use DateTimeInterface;
use DOMDocument;
use DOMElement;
use DOMXPath;
use League\Csv\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * Extrae filas crudas desde archivos exportados por sistemas externos:
 * - Tablas HTML guardadas con extensión .xls
 * - XML SpreadsheetML 2003 guardado como .xls
 * - Excel binario 97-2003 BIFF8 (.xls)
 * - Excel OpenXML (.xlsx)
 * - Archivos delimitados (.csv / .txt / TSV)
 */
final class SpreadsheetRowsExtractor
{
    public function __construct(
        private readonly Biff8XlsReader $biff8Reader,
    ) {}

    /**
     * @return array{format: string, rows: list<list<string>>}
     */
    public function extract(string $filePath): array
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new RuntimeException('No se pudo leer el archivo cargado.');
        }

        $head = (string) file_get_contents($filePath, false, null, 0, 4096);

        if ($head === '') {
            return ['format' => 'empty', 'rows' => []];
        }

        // 1. OpenXML .xlsx (firma ZIP PK\x03\x04)
        if (str_starts_with($head, "PK\x03\x04")) {
            return [
                'format' => 'xlsx',
                'rows' => $this->readXlsx($filePath),
            ];
        }

        // 2. Excel binario 97-2003 OLE2 / BIFF8 .xls
        if (str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            return [
                'format' => 'biff8_xls',
                'rows' => $this->biff8Reader->read($filePath),
            ];
        }

        $rawText = (string) file_get_contents($filePath);
        $utf8Text = $this->normalizeToUtf8($rawText);

        // 3. SpreadsheetML XML 2003 guardado como .xls
        if (
            stripos($utf8Text, '<Workbook') !== false
            && stripos($utf8Text, '<Row') !== false
        ) {
            return [
                'format' => 'xml_xls',
                'rows' => $this->readXmlSpreadsheet($utf8Text),
            ];
        }

        // 4. Tabla HTML exportada como .xls
        if (
            stripos($utf8Text, '<table') !== false
            || stripos($utf8Text, '<tr') !== false
        ) {
            return [
                'format' => 'html_xls',
                'rows' => $this->readHtmlTable($utf8Text),
            ];
        }

        // 5. CSV / TSV / texto delimitado
        return [
            'format' => 'csv',
            'rows' => $this->readDelimitedText($utf8Text),
        ];
    }

    /**
     * @return list<list<string>>
     */
    private function readXlsx(string $filePath): array
    {
        $reader = new XlsxReader;
        $reader->open($filePath);

        $rows = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $line = [];
                    foreach ($row->getCells() as $cell) {
                        $val = $cell->getValue();
                        if ($val instanceof DateTimeInterface) {
                            $line[] = $val->format('Y-m-d H:i:s');
                        } elseif (is_bool($val)) {
                            $line[] = $val ? '1' : '0';
                        } elseif (is_scalar($val)) {
                            $line[] = $this->cleanCellString((string) $val);
                        } else {
                            $line[] = '';
                        }
                    }

                    if ($this->hasNonEmptyCell($line)) {
                        $rows[] = $line;
                    }
                }

                if ($rows !== []) {
                    break;
                }
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function readHtmlTable(string $html): array
    {
        $prevUseErrors = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $sanitizedHtml = preg_replace('/charset\s*=\s*[a-zA-Z0-9\-_]+/i', 'charset=UTF-8', $html) ?? $html;

            if (stripos($sanitizedHtml, '<html') === false) {
                $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"></head><body>'
                    . $sanitizedHtml
                    . '</body></html>';
            } else {
                $wrapped = '<?xml encoding="UTF-8">' . $sanitizedHtml;
            }

            $dom->loadHTML($wrapped, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

            $xpath = new DOMXPath($dom);
            $tables = $xpath->query('//table[not(.//table)]');

            if ($tables === false || $tables->length === 0) {
                $tables = $dom->getElementsByTagName('table');
            }

            $bestRows = [];
            $bestScore = 0;

            if ($tables->length > 0) {
                foreach ($tables as $table) {
                    if (! $table instanceof DOMElement) {
                        continue;
                    }

                    $extracted = $this->extractRowsFromTableElement($table);
                    $score = count($extracted) * max(1, count($extracted[0] ?? []));

                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestRows = $extracted;
                    }
                }
            } else {
                foreach ($dom->getElementsByTagName('tr') as $tr) {
                    if (! $tr instanceof DOMElement) {
                        continue;
                    }

                    $line = $this->extractCellsFromTrElement($tr);
                    if ($this->hasNonEmptyCell($line)) {
                        $bestRows[] = $line;
                    }
                }
            }

            return $bestRows;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    /**
     * @return list<list<string>>
     */
    private function extractRowsFromTableElement(DOMElement $table): array
    {
        $rows = [];

        foreach ($table->getElementsByTagName('tr') as $tr) {
            if (! $tr instanceof DOMElement) {
                continue;
            }

            $line = $this->extractCellsFromTrElement($tr);
            if ($this->hasNonEmptyCell($line)) {
                $rows[] = $line;
            }
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function extractCellsFromTrElement(DOMElement $tr): array
    {
        $line = [];

        foreach ($tr->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if ($tag !== 'td' && $tag !== 'th') {
                continue;
            }

            $value = $this->cleanCellString($child->textContent);
            $colspan = max(1, min(20, (int) ($child->getAttribute('colspan') ?: 1)));

            $line[] = $value;
            for ($c = 1; $c < $colspan; $c++) {
                $line[] = '';
            }
        }

        return $line;
    }

    /**
     * @return list<list<string>>
     */
    private function readXmlSpreadsheet(string $xml): array
    {
        $prevUseErrors = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->loadXML($xml, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

            $rows = [];

            foreach ($dom->getElementsByTagName('Row') as $rowNode) {
                if (! $rowNode instanceof DOMElement) {
                    continue;
                }

                $line = [];
                $colIndex = 0;

                foreach ($rowNode->childNodes as $cellNode) {
                    if (! $cellNode instanceof DOMElement || $cellNode->localName !== 'Cell') {
                        continue;
                    }

                    $explicitIdx = $cellNode->getAttribute('ss:Index') ?: $cellNode->getAttributeNS(
                        'urn:schemas-microsoft-com:office:spreadsheet',
                        'Index',
                    );

                    if ($explicitIdx !== '' && (int) $explicitIdx > 0) {
                        $targetIdx = (int) $explicitIdx - 1;
                        while ($colIndex < $targetIdx) {
                            $line[] = '';
                            $colIndex++;
                        }
                    }

                    $line[] = $this->cleanCellString($cellNode->textContent);
                    $colIndex++;
                }

                if ($this->hasNonEmptyCell($line)) {
                    $rows[] = $line;
                }
            }

            return $rows;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    /**
     * @return list<list<string>>
     */
    private function readDelimitedText(string $text): array
    {
        $delimiter = $this->detectDelimiter($text);
        $csv = CsvReader::fromString($text);
        $csv->setDelimiter($delimiter);
        $csv->setEscape('');

        $rows = [];
        foreach ($csv->getRecords() as $record) {
            $line = array_values(array_map(fn (mixed $cell): string => $this->cleanCellString((string) $cell), $record));
            if ($this->hasNonEmptyCell($line)) {
                $rows[] = $line;
            }
        }

        return $rows;
    }

    private function detectDelimiter(string $text): string
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/', substr($text, 0, 8192)) ?: []),
            static fn (string $line): bool => $line !== '',
        ));

        $sample = array_slice($lines, 0, 5);
        if ($sample === []) {
            return ',';
        }

        $candidates = [',', ';', "\t", '|'];
        $bestDelimiter = ',';
        $bestScore = -1;

        foreach ($candidates as $candidate) {
            $counts = array_map(
                static fn (string $line): int => count(str_getcsv($line, $candidate, '"', '')),
                $sample,
            );
            $firstCount = $counts[0];
            if ($firstCount <= 1) {
                continue;
            }

            $consistent = count(array_filter($counts, static fn (int $c): bool => $c === $firstCount));
            $score = ($firstCount * 10) + ($consistent * 5);

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestDelimiter = $candidate;
            }
        }

        return $bestDelimiter;
    }

    private function normalizeToUtf8(string $raw): string
    {
        // Eliminar BOM UTF-8 / UTF-16
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            return substr($raw, 3);
        }

        if (str_starts_with($raw, "\xFF\xFE")) {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        }

        if (str_starts_with($raw, "\xFE\xFF")) {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        }

        if (mb_check_encoding($raw, 'UTF-8')) {
            return $raw;
        }

        return mb_convert_encoding($raw, 'UTF-8', 'Windows-1252,ISO-8859-1');
    }

    private function cleanCellString(string $value): string
    {
        $cleaned = str_replace(["\u{00A0}", "\r", "\n", "\t"], ' ', $value);
        $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned;

        return trim($cleaned);
    }

    /**
     * @param  list<string>  $cells
     */
    private function hasNonEmptyCell(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== '') {
                return true;
            }
        }

        return false;
    }
}
