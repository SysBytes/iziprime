<?php

declare(strict_types=1);

namespace App\Services\Imports;

use RuntimeException;

/**
 * Lector ligero en PHP puro para archivos binarios Excel 97-2003 (OLE2 / BIFF8 .xls).
 */
final class Biff8XlsReader
{
    private const string OLE_SIGNATURE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
    private const int ENDOFCHAIN = 0xFFFFFFFE;
    private const int FREESECT = 0xFFFFFFFF;

    /**
     * @return list<list<string>>
     */
    public function read(string $filePath): array
    {
        $bytes = file_get_contents($filePath);

        if ($bytes === false || ! str_starts_with($bytes, self::OLE_SIGNATURE)) {
            throw new RuntimeException('El archivo no tiene una firma OLE2 / BIFF8 válida.');
        }

        $workbookStream = $this->extractWorkbookStream($bytes);

        return $this->parseBiffWorkbook($workbookStream);
    }

    private function extractWorkbookStream(string $bytes): string
    {
        $sectorShift = $this->u16($bytes, 30);
        $miniSectorShift = $this->u16($bytes, 32);
        $sectorSize = 1 << $sectorShift;
        $miniSectorSize = 1 << $miniSectorShift;

        $firstDirSector = $this->u32($bytes, 48);
        $miniCutoff = $this->u32($bytes, 56);
        $firstMiniFatSector = $this->u32($bytes, 60);
        $numMiniFatSectors = $this->u32($bytes, 64);
        $firstDifatSector = $this->u32($bytes, 68);
        $numDifatSectors = $this->u32($bytes, 72);

        $difat = [];
        for ($i = 0; $i < 109; $i++) {
            $sect = $this->u32($bytes, 76 + ($i * 4));
            if ($sect !== self::FREESECT && $sect !== self::ENDOFCHAIN) {
                $difat[] = $sect;
            }
        }

        $difatSector = $firstDifatSector;
        $entriesPerSector = intdiv($sectorSize, 4) - 1;
        for ($d = 0; $d < $numDifatSectors && $difatSector < self::ENDOFCHAIN; $d++) {
            $offset = ($difatSector + 1) * $sectorSize;
            for ($i = 0; $i < $entriesPerSector; $i++) {
                $sect = $this->u32($bytes, $offset + ($i * 4));
                if ($sect !== self::FREESECT && $sect !== self::ENDOFCHAIN) {
                    $difat[] = $sect;
                }
            }
            $difatSector = $this->u32($bytes, $offset + ($entriesPerSector * 4));
        }

        $fat = [];
        $intsPerSector = intdiv($sectorSize, 4);
        foreach ($difat as $fatSector) {
            $offset = ($fatSector + 1) * $sectorSize;
            for ($i = 0; $i < $intsPerSector; $i++) {
                $pos = $offset + ($i * 4);
                if ($pos + 4 <= strlen($bytes)) {
                    $fat[] = $this->u32($bytes, $pos);
                }
            }
        }

        $dirStream = $this->readChain($bytes, $fat, $firstDirSector, $sectorSize);
        $dirCount = intdiv(strlen($dirStream), 128);

        $rootStart = self::ENDOFCHAIN;
        $targetStart = null;
        $targetSize = 0;

        for ($i = 0; $i < $dirCount; $i++) {
            $entry = substr($dirStream, $i * 128, 128);
            $nameLen = $this->u16($entry, 64);
            $type = ord($entry[66]);
            $startSector = $this->u32($entry, 116);
            $streamSize = $this->u32($entry, 120);

            if ($type === 5) {
                $rootStart = $startSector;

                continue;
            }

            if ($type !== 2 || $nameLen < 2) {
                continue;
            }

            $rawName = substr($entry, 0, max(0, $nameLen - 2));
            $name = strtolower(mb_convert_encoding($rawName, 'UTF-8', 'UTF-16LE'));

            if ($name === 'workbook' || $name === 'book') {
                $targetStart = $startSector;
                $targetSize = $streamSize;
                break;
            }
        }

        if ($targetStart === null) {
            throw new RuntimeException('No se encontró el flujo Workbook dentro del archivo .xls.');
        }

        if ($targetSize >= $miniCutoff || $rootStart >= self::ENDOFCHAIN) {
            $data = $this->readChain($bytes, $fat, $targetStart, $sectorSize);

            return substr($data, 0, $targetSize);
        }

        $miniFatRaw = $numMiniFatSectors > 0 && $firstMiniFatSector < self::ENDOFCHAIN
            ? $this->readChain($bytes, $fat, $firstMiniFatSector, $sectorSize)
            : '';
        $miniFat = [];
        $miniCount = intdiv(strlen($miniFatRaw), 4);
        for ($i = 0; $i < $miniCount; $i++) {
            $miniFat[] = $this->u32($miniFatRaw, $i * 4);
        }

        $miniContainer = $this->readChain($bytes, $fat, $rootStart, $sectorSize);
        $out = '';
        $curr = $targetStart;
        $guard = 0;
        while ($curr < self::ENDOFCHAIN && $guard < 200000) {
            $out .= substr($miniContainer, $curr * $miniSectorSize, $miniSectorSize);
            $curr = $miniFat[$curr] ?? self::ENDOFCHAIN;
            $guard++;
        }

        return substr($out, 0, $targetSize);
    }

    /**
     * @param  list<int>  $fat
     */
    private function readChain(string $bytes, array $fat, int $startSector, int $sectorSize): string
    {
        $out = '';
        $curr = $startSector;
        $guard = 0;
        $len = strlen($bytes);

        while ($curr < self::ENDOFCHAIN && $guard < 200000) {
            $offset = ($curr + 1) * $sectorSize;
            if ($offset + $sectorSize > $len) {
                $out .= substr($bytes, $offset);
                break;
            }
            $out .= substr($bytes, $offset, $sectorSize);
            $curr = $fat[$curr] ?? self::ENDOFCHAIN;
            $guard++;
        }

        return $out;
    }

    /**
     * @return list<list<string>>
     */
    private function parseBiffWorkbook(string $stream): array
    {
        $records = [];
        $pos = 0;
        $len = strlen($stream);

        while ($pos + 4 <= $len) {
            $code = $this->u16($stream, $pos);
            $recLen = $this->u16($stream, $pos + 2);
            $data = substr($stream, $pos + 4, $recLen);
            $records[] = [$code, $data];
            $pos += 4 + $recLen;
        }

        $sst = [];
        $grid = [];
        $inWorksheet = false;
        $worksheetDone = false;
        $pendingFormulaCell = null;

        $totalRecords = count($records);
        for ($i = 0; $i < $totalRecords; $i++) {
            [$code, $data] = $records[$i];

            if ($code === 0x00FC) {
                $chunks = [$data];
                while ($i + 1 < $totalRecords && $records[$i + 1][0] === 0x003C) {
                    $i++;
                    $chunks[] = $records[$i][1];
                }
                $sst = $this->parseSst($chunks);

                continue;
            }

            if ($worksheetDone) {
                continue;
            }

            if ($code === 0x0809 && strlen($data) >= 4) {
                $substreamType = $this->u16($data, 2);
                $inWorksheet = ($substreamType === 0x0010);

                continue;
            }

            if (! $inWorksheet) {
                continue;
            }

            if ($code === 0x000A) {
                $inWorksheet = false;
                $worksheetDone = true;

                continue;
            }

            if ($code === 0x0207 && $pendingFormulaCell !== null) {
                [$fRow, $fCol] = $pendingFormulaCell;
                $grid[$fRow][$fCol] = $this->readBiffUnicodeString($data, 0, 2)[0];
                $pendingFormulaCell = null;

                continue;
            }

            $pendingFormulaCell = null;

            switch ($code) {
                case 0x00FD: // LABELSST
                    if (strlen($data) >= 10) {
                        $row = $this->u16($data, 0);
                        $col = $this->u16($data, 2);
                        $idx = $this->u32($data, 6);
                        $grid[$row][$col] = $sst[$idx] ?? '';
                    }
                    break;

                case 0x0204: // LABEL
                    if (strlen($data) >= 8) {
                        $row = $this->u16($data, 0);
                        $col = $this->u16($data, 2);
                        $grid[$row][$col] = $this->readBiffUnicodeString($data, 6, 2)[0];
                    }
                    break;

                case 0x0203: // NUMBER
                    if (strlen($data) >= 14) {
                        $row = $this->u16($data, 0);
                        $col = $this->u16($data, 2);
                        $val = unpack('e', substr($data, 6, 8))[1];
                        $grid[$row][$col] = $this->formatNumeric($val);
                    }
                    break;

                case 0x027E: // RK
                    if (strlen($data) >= 10) {
                        $row = $this->u16($data, 0);
                        $col = $this->u16($data, 2);
                        $rk = $this->u32($data, 6);
                        $grid[$row][$col] = $this->formatNumeric($this->decodeRk($rk));
                    }
                    break;

                case 0x00BD: // MULRK
                    $dLen = strlen($data);
                    if ($dLen >= 6) {
                        $row = $this->u16($data, 0);
                        $firstCol = $this->u16($data, 2);
                        $lastCol = $this->u16($data, $dLen - 2);
                        $offset = 4;
                        for ($col = $firstCol; $col <= $lastCol && $offset + 6 <= $dLen - 2; $col++) {
                            $rk = $this->u32($data, $offset + 2);
                            $grid[$row][$col] = $this->formatNumeric($this->decodeRk($rk));
                            $offset += 6;
                        }
                    }
                    break;

                case 0x0006: // FORMULA
                    if (strlen($data) >= 14) {
                        $row = $this->u16($data, 0);
                        $col = $this->u16($data, 2);
                        if (ord($data[12]) === 0xFF && ord($data[13]) === 0xFF && ord($data[6]) === 0) {
                            $pendingFormulaCell = [$row, $col];
                        } else {
                            $val = unpack('e', substr($data, 6, 8))[1];
                            if (is_finite($val)) {
                                $grid[$row][$col] = $this->formatNumeric($val);
                            }
                        }
                    }
                    break;
            }
        }

        if ($grid === []) {
            return [];
        }

        ksort($grid);
        $maxCol = 0;
        foreach ($grid as $cols) {
            if ($cols !== []) {
                $maxCol = max($maxCol, max(array_keys($cols)));
            }
        }

        $rows = [];
        foreach ($grid as $cols) {
            $line = [];
            for ($c = 0; $c <= $maxCol; $c++) {
                $line[] = trim((string) ($cols[$c] ?? ''));
            }
            $rows[] = $line;
        }

        return $rows;
    }

    /**
     * @param  list<string>  $chunks
     * @return list<string>
     */
    private function parseSst(array $chunks): array
    {
        if ($chunks === [] || strlen($chunks[0]) < 8) {
            return [];
        }

        $uniqueCount = $this->u32($chunks[0], 4);
        $chunkIdx = 0;
        $pos = 8;
        $strings = [];

        $advanceChunkIfEmpty = static function () use (&$chunkIdx, &$pos, $chunks): bool {
            while ($chunkIdx < count($chunks) && $pos >= strlen($chunks[$chunkIdx])) {
                $chunkIdx++;
                $pos = 0;
            }

            return $chunkIdx < count($chunks);
        };

        for ($s = 0; $s < $uniqueCount; $s++) {
            if (! $advanceChunkIfEmpty()) {
                break;
            }

            $chunk = $chunks[$chunkIdx];
            if ($pos + 3 > strlen($chunk)) {
                break;
            }

            $charCount = $this->u16($chunk, $pos);
            $flags = ord($chunk[$pos + 2]);
            $pos += 3;

            $isUtf16 = ($flags & 0x01) !== 0;
            $hasExt = ($flags & 0x04) !== 0;
            $hasRich = ($flags & 0x08) !== 0;

            $richRuns = 0;
            if ($hasRich) {
                $richRuns = $this->u16($chunk, $pos);
                $pos += 2;
            }

            $extSize = 0;
            if ($hasExt) {
                $extSize = $this->u32($chunk, $pos);
                $pos += 4;
            }

            $text = '';
            $remainingChars = $charCount;

            while ($remainingChars > 0) {
                if ($pos >= strlen($chunks[$chunkIdx])) {
                    $chunkIdx++;
                    if ($chunkIdx >= count($chunks) || $chunks[$chunkIdx] === '') {
                        break;
                    }
                    $isUtf16 = (ord($chunks[$chunkIdx][0]) & 0x01) !== 0;
                    $pos = 1;
                }

                $cur = $chunks[$chunkIdx];
                $bytesPerChar = $isUtf16 ? 2 : 1;
                $availChars = intdiv(strlen($cur) - $pos, $bytesPerChar);
                $takeChars = min($remainingChars, $availChars);

                if ($takeChars <= 0) {
                    break;
                }

                $slice = substr($cur, $pos, $takeChars * $bytesPerChar);
                $pos += $takeChars * $bytesPerChar;
                $remainingChars -= $takeChars;

                $text .= $isUtf16
                    ? mb_convert_encoding($slice, 'UTF-8', 'UTF-16LE')
                    : mb_convert_encoding($slice, 'UTF-8', 'ISO-8859-1');
            }

            $skipBytes = ($richRuns * 4) + $extSize;
            while ($skipBytes > 0 && $chunkIdx < count($chunks)) {
                $avail = strlen($chunks[$chunkIdx]) - $pos;
                if ($avail >= $skipBytes) {
                    $pos += $skipBytes;
                    $skipBytes = 0;
                } else {
                    $skipBytes -= max(0, $avail);
                    $chunkIdx++;
                    $pos = 0;
                }
            }

            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function readBiffUnicodeString(string $data, int $offset, int $lenBytes): array
    {
        $dLen = strlen($data);
        if ($offset + $lenBytes + 1 > $dLen) {
            return ['', $dLen];
        }

        $charCount = $lenBytes === 2 ? $this->u16($data, $offset) : ord($data[$offset]);
        $flags = ord($data[$offset + $lenBytes]);
        $pos = $offset + $lenBytes + 1;

        $isUtf16 = ($flags & 0x01) !== 0;
        $hasExt = ($flags & 0x04) !== 0;
        $hasRich = ($flags & 0x08) !== 0;

        $richRuns = 0;
        if ($hasRich && $pos + 2 <= $dLen) {
            $richRuns = $this->u16($data, $pos);
            $pos += 2;
        }

        $extSize = 0;
        if ($hasExt && $pos + 4 <= $dLen) {
            $extSize = $this->u32($data, $pos);
            $pos += 4;
        }

        $byteLen = $charCount * ($isUtf16 ? 2 : 1);
        $raw = substr($data, $pos, $byteLen);
        $pos += $byteLen + ($richRuns * 4) + $extSize;

        $str = $isUtf16
            ? mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE')
            : mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');

        return [$str, $pos];
    }

    private function decodeRk(int $rk): float
    {
        $isMul100 = ($rk & 0x01) !== 0;
        $isInt = ($rk & 0x02) !== 0;

        if ($isInt) {
            $signed = $rk >> 2;
            if (($rk & 0x80000000) !== 0) {
                $signed |= (~0 << 30);
            }
            $val = (float) $signed;
        } else {
            $highBytes = pack('V', $rk & 0xFFFFFFFC);
            $val = (float) unpack('e', "\x00\x00\x00\x00" . $highBytes)[1];
        }

        return $isMul100 ? ($val / 100.0) : $val;
    }

    private function formatNumeric(float $val): string
    {
        if (abs($val - round($val)) < 1e-9) {
            return (string) (int) round($val);
        }

        return rtrim(rtrim(number_format($val, 4, '.', ''), '0'), '.');
    }

    private function u16(string $data, int $offset): int
    {
        return unpack('v', substr($data, $offset, 2))[1];
    }

    private function u32(string $data, int $offset): int
    {
        return unpack('V', substr($data, $offset, 4))[1];
    }
}
