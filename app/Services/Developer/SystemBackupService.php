<?php

declare(strict_types=1);

namespace App\Services\Developer;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use ZipArchive;

final class SystemBackupService
{
    private const array EXCLUDED_PRIVATE_ROOTS = [
        'backups',
        'livewire-tmp',
    ];

    private const array EXCLUDED_FILENAMES = [
        '.gitignore',
        '.gitkeep',
        '.DS_Store',
        'Thumbs.db',
    ];

    public function backupsDirectory(): string
    {
        $dir = storage_path('app/private/backups');

        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $gitignore = $dir . DIRECTORY_SEPARATOR . '.gitignore';
        if (! File::exists($gitignore)) {
            File::put($gitignore, "*\n!.gitignore\n");
        }

        return $dir;
    }

    /**
     * Resumen del estado actual de base de datos, archivos cargados y respaldos almacenados.
     *
     * @return array{
     *     db_name: string,
     *     db_tables_count: int,
     *     db_size_human: string,
     *     files_count: int,
     *     files_size_human: string,
     *     backups_count: int,
     *     backups_size_human: string
     * }
     */
    public function overviewMetrics(): array
    {
        $dbName = (string) DB::connection()->getDatabaseName();
        $dbStats = DB::selectOne(
            'SELECT COUNT(*) AS tables_count, COALESCE(SUM(data_length + index_length), 0) AS total_bytes
             FROM information_schema.TABLES
             WHERE table_schema = ?',
            [$dbName],
        );

        $filesToBackup = $this->collectUploadableFiles();
        $filesBytes = 0;
        foreach ($filesToBackup as $entry) {
            $filesBytes += $entry['size'];
        }

        $backups = $this->listBackups();
        $backupsBytes = 0;
        foreach ($backups as $b) {
            $backupsBytes += (int) $b['size_bytes'];
        }

        return [
            'db_name' => $dbName,
            'db_tables_count' => (int) ($dbStats->tables_count ?? 0),
            'db_size_human' => $this->formatBytes((int) ($dbStats->total_bytes ?? 0)),
            'files_count' => count($filesToBackup),
            'files_size_human' => $this->formatBytes($filesBytes),
            'backups_count' => count($backups),
            'backups_size_human' => $this->formatBytes($backupsBytes),
        ];
    }

    /**
     * Lista todos los respaldos `.zip` disponibles ordenados del más reciente al más antiguo.
     *
     * @return list<array{
     *     filename: string,
     *     type: string,
     *     type_label: string,
     *     note: ?string,
     *     created_at: string,
     *     timestamp: int,
     *     size_bytes: int,
     *     size_human: string,
     *     has_database: bool,
     *     has_files: bool,
     *     tables_count: int,
     *     files_count: int
     * }>
     */
    public function listBackups(): array
    {
        $dir = $this->backupsDirectory();
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.zip') ?: [];
        $items = [];

        foreach ($files as $fullPath) {
            if (! is_file($fullPath)) {
                continue;
            }

            $filename = basename($fullPath);
            $mtime = filemtime($fullPath) ?: time();
            $sizeBytes = filesize($fullPath) ?: 0;
            $manifest = $this->readManifestFromZip($fullPath);

            $type = (string) ($manifest['type'] ?? 'full');
            $hasDb = (bool) ($manifest['has_database'] ?? in_array($type, ['full', 'database'], true));
            $hasFiles = (bool) ($manifest['has_files'] ?? in_array($type, ['full', 'files'], true));
            $createdAt = isset($manifest['created_at']) && is_string($manifest['created_at'])
                ? Carbon::parse($manifest['created_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i:s')
                : Carbon::createFromTimestamp($mtime)->timezone(config('app.timezone'))->format('d/m/Y H:i:s');

            $items[] = [
                'filename' => $filename,
                'type' => $type,
                'type_label' => $this->typeLabel($type),
                'note' => isset($manifest['note']) && is_string($manifest['note']) && $manifest['note'] !== '' ? $manifest['note'] : null,
                'created_at' => $createdAt,
                'timestamp' => $mtime,
                'size_bytes' => $sizeBytes,
                'size_human' => $this->formatBytes($sizeBytes),
                'has_database' => $hasDb,
                'has_files' => $hasFiles,
                'tables_count' => (int) ($manifest['tables_count'] ?? 0),
                'files_count' => (int) ($manifest['files_count'] ?? 0),
            ];
        }

        usort($items, static fn (array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);

        return $items;
    }

    /**
     * Crea un respaldo `.zip` (base de datos + archivos, solo BD o solo archivos) sin depender de `mysqldump`.
     *
     * @return array{filename: string, size_human: string, tables_count: int, files_count: int}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function createBackup(string $type, User $developer, ?string $note = null): array
    {
        $this->authorizeDeveloper($developer);

        if (! in_array($type, ['full', 'database', 'files'], true)) {
            throw ValidationException::withMessages([
                'type' => 'Tipo de respaldo no válido.',
            ]);
        }

        $includeDb = in_array($type, ['full', 'database'], true);
        $includeFiles = in_array($type, ['full', 'files'], true);

        $stamp = now()->format('Ymd_His');
        $filename = "iziprime_{$type}_{$stamp}.zip";
        $fullPath = $this->backupsDirectory() . DIRECTORY_SEPARATOR . $filename;

        $zip = new ZipArchive;
        if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No fue posible crear el archivo ZIP de respaldo.');
        }

        $tablesCount = 0;
        $rowsCount = 0;
        $filesCount = 0;

        try {
            if ($includeDb) {
                [$sqlDump, $tablesCount, $rowsCount] = $this->generateMysqlDump();
                $zip->addFromString('database.sql', $sqlDump);
            }

            if ($includeFiles) {
                $files = $this->collectUploadableFiles();
                foreach ($files as $entry) {
                    $zip->addFile($entry['real_path'], $entry['zip_path']);
                    $filesCount++;
                }
            }

            $manifest = [
                'app' => 'IZIPrime Logistics',
                'format_version' => 1,
                'type' => $type,
                'has_database' => $includeDb,
                'has_files' => $includeFiles,
                'tables_count' => $tablesCount,
                'rows_count' => $rowsCount,
                'files_count' => $filesCount,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'created_by' => $developer->email,
                'created_at' => now()->toIso8601String(),
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
            ];

            $zip->addFromString(
                'manifest.json',
                json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            );
        } finally {
            $zip->close();
        }

        $sizeBytes = is_file($fullPath) ? (filesize($fullPath) ?: 0) : 0;

        return [
            'filename' => $filename,
            'size_human' => $this->formatBytes($sizeBytes),
            'tables_count' => $tablesCount,
            'files_count' => $filesCount,
        ];
    }

    /**
     * Valida e importa un archivo `.zip` externo de respaldo a la carpeta segura de respaldos.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function importUploadedBackup(UploadedFile $uploadedFile, User $developer): string
    {
        $this->authorizeDeveloper($developer);

        $realPath = $uploadedFile->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                'backup_file' => 'No se pudo leer el archivo de respaldo cargado.',
            ]);
        }

        $zip = new ZipArchive;
        if ($zip->open($realPath) !== true) {
            throw ValidationException::withMessages([
                'backup_file' => 'El archivo seleccionado no es un archivo .zip válido.',
            ]);
        }

        $hasSql = $zip->locateName('database.sql') !== false;
        $hasManifest = $zip->locateName('manifest.json') !== false;
        $hasFilesEntry = false;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string) $zip->getNameIndex($i);
            if (str_starts_with($entryName, 'files/')) {
                $hasFilesEntry = true;
                break;
            }
        }

        $zip->close();

        if (! $hasSql && ! $hasFilesEntry && ! $hasManifest) {
            throw ValidationException::withMessages([
                'backup_file' => 'El ZIP no corresponde a un respaldo válido de IZIPrime (no contiene database.sql ni carpeta files/).',
            ]);
        }

        $originalBase = preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'imported';
        $targetFilename = 'uploaded_' . now()->format('Ymd_His') . '_' . substr($originalBase, 0, 50) . '.zip';
        $targetPath = $this->backupsDirectory() . DIRECTORY_SEPARATOR . $targetFilename;

        File::copy($realPath, $targetPath);

        return $targetFilename;
    }

    /**
     * Restaura un respaldo `.zip` (base de datos, archivos o ambos), preservando al usuario Developer activo.
     *
     * @return array{
     *     safety_backup: ?string,
     *     statements_executed: int,
     *     files_restored: int
     * }
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function restoreBackup(
        string $filename,
        string $scope,
        User $developer,
        bool $createSafetyBackup = true,
    ): array {
        $this->authorizeDeveloper($developer);

        $fullPath = $this->resolveSafeBackupPath($filename);
        if (! in_array($scope, ['auto', 'database_only', 'files_only'], true)) {
            throw ValidationException::withMessages([
                'scope' => 'Alcance de restauración no válido.',
            ]);
        }

        $safetyFilename = null;
        if ($createSafetyBackup) {
            $safety = $this->createBackup('full', $developer, "Pre-restauración automática antes de {$filename}");
            $safetyFilename = $safety['filename'];
        }

        $zip = new ZipArchive;
        if ($zip->open($fullPath) !== true) {
            throw ValidationException::withMessages([
                'filename' => 'No fue posible abrir el archivo ZIP seleccionado.',
            ]);
        }

        $statementsExecuted = 0;
        $filesRestored = 0;

        // Snapshot del Developer actual para garantizar que nunca pierda su acceso si restaura un backup antiguo
        $developerSnapshot = $developer->getAttributes();

        try {
            $hasSql = $zip->locateName('database.sql') !== false;

            if (in_array($scope, ['auto', 'database_only'], true) && $hasSql) {
                $sql = $zip->getFromName('database.sql');
                if (! is_string($sql) || trim($sql) === '') {
                    throw ValidationException::withMessages([
                        'filename' => 'El archivo database.sql dentro del respaldo está vacío.',
                    ]);
                }

                $statementsExecuted = $this->executeSqlDump($sql, $developerSnapshot);
            } elseif ($scope === 'database_only' && ! $hasSql) {
                throw ValidationException::withMessages([
                    'scope' => 'Este respaldo no incluye base de datos (database.sql).',
                ]);
            }

            if (in_array($scope, ['auto', 'files_only'], true)) {
                $filesRestored = $this->extractFilesFromZip($zip);

                if ($scope === 'files_only' && $filesRestored === 0) {
                    throw ValidationException::withMessages([
                        'scope' => 'Este respaldo no contiene archivos cargados para restaurar.',
                    ]);
                }
            }
        } finally {
            $zip->close();
        }

        return [
            'safety_backup' => $safetyFilename,
            'statements_executed' => $statementsExecuted,
            'files_restored' => $filesRestored,
        ];
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function resolveDownloadPath(string $filename, User $developer): string
    {
        $this->authorizeDeveloper($developer);

        return $this->resolveSafeBackupPath($filename);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function deleteBackup(string $filename, User $developer): void
    {
        $this->authorizeDeveloper($developer);

        $path = $this->resolveSafeBackupPath($filename);
        File::delete($path);
    }

    /**
     * Archiva en `storage/app/private/imports/` una copia del archivo Excel importado para incluirlo en respaldos.
     */
    public function archiveImportedSpreadsheet(string $sourcePath, string $batchCode, string $originalFilename): ?string
    {
        if (! is_file($sourcePath)) {
            return null;
        }

        $importsDir = storage_path('app/private/imports');
        if (! File::isDirectory($importsDir)) {
            File::makeDirectory($importsDir, 0755, true);
        }

        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($originalFilename)) ?: 'lote.xls';
        $targetName = "{$batchCode}_{$safeName}";
        $targetPath = $importsDir . DIRECTORY_SEPARATOR . $targetName;

        File::copy($sourcePath, $targetPath);

        return $targetPath;
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeDeveloper(User $user): void
    {
        if (! $user->is_active || ! $user->isDeveloper()) {
            throw new AuthorizationException('Esta sección es exclusiva para el super usuario Developer.');
        }
    }

    /**
     * Genera un volcado SQL completo usando PDO nativo (sin requerir `mysqldump`),
     * excluyendo columnas generadas (`GENERATED`) de las sentencias `INSERT`.
     *
     * @return array{0: string, 1: int, 2: int}
     */
    private function generateMysqlDump(): array
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        $dbName = (string) $connection->getDatabaseName();

        $tablesRows = DB::select('SHOW FULL TABLES WHERE Table_type = ?', ['BASE TABLE']);
        $tables = [];
        foreach ($tablesRows as $row) {
            $values = array_values((array) $row);
            if (isset($values[0]) && is_string($values[0])) {
                $tables[] = $values[0];
            }
        }

        $lines = [
            '-- IZIPrime Logistics MySQL Backup',
            '-- Generated at: ' . now()->toIso8601String(),
            '-- Database: ' . $dbName,
            'SET NAMES utf8mb4;',
            'SET FOREIGN_KEY_CHECKS = 0;',
            '',
        ];

        $totalRows = 0;

        foreach ($tables as $table) {
            $quotedTable = '`' . str_replace('`', '``', $table) . '`';
            $createRow = (array) DB::selectOne("SHOW CREATE TABLE {$quotedTable}");
            $createValues = array_values($createRow);
            $createSql = (string) ($createValues[1] ?? '');

            if ($createSql === '') {
                continue;
            }

            $lines[] = "-- Table: {$table}";
            $lines[] = "DROP TABLE IF EXISTS {$quotedTable};";
            $lines[] = $createSql . ';';

            // Obtener únicamente columnas NO generadas para evitar Error 3105 en columnas GENERATED
            $colsRows = DB::select(
                "SELECT COLUMN_NAME
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND EXTRA NOT LIKE '%GENERATED%'
                 ORDER BY ORDINAL_POSITION ASC",
                [$dbName, $table],
            );

            $insertableCols = [];
            foreach ($colsRows as $colRow) {
                $insertableCols[] = (string) $colRow->COLUMN_NAME;
            }

            if ($insertableCols === []) {
                $lines[] = '';
                continue;
            }

            $quotedColsList = implode(', ', array_map(
                static fn (string $col): string => '`' . str_replace('`', '``', $col) . '`',
                $insertableCols,
            ));

            $stmt = $pdo->query("SELECT {$quotedColsList} FROM {$quotedTable}");
            if ($stmt === false) {
                $lines[] = '';
                continue;
            }

            $batchValues = [];
            while ($record = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $escapedCells = [];
                foreach ($insertableCols as $col) {
                    $val = $record[$col] ?? null;
                    if ($val === null) {
                        $escapedCells[] = 'NULL';
                    } elseif (is_int($val) || is_float($val)) {
                        $escapedCells[] = (string) $val;
                    } else {
                        $escapedCells[] = $pdo->quote((string) $val);
                    }
                }

                $batchValues[] = '(' . implode(', ', $escapedCells) . ')';
                $totalRows++;

                if (count($batchValues) >= 200) {
                    $lines[] = "INSERT INTO {$quotedTable} ({$quotedColsList}) VALUES\n" . implode(",\n", $batchValues) . ';';
                    $batchValues = [];
                }
            }

            if ($batchValues !== []) {
                $lines[] = "INSERT INTO {$quotedTable} ({$quotedColsList}) VALUES\n" . implode(",\n", $batchValues) . ';';
            }

            $lines[] = '';
        }

        $lines[] = 'SET FOREIGN_KEY_CHECKS = 1;';
        $lines[] = '';

        return [implode("\n", $lines), count($tables), $totalRows];
    }

    /**
     * Ejecuta un volcado SQL sentencia por sentencia respetando cadenas entrecomilladas,
     * y asegura que el usuario Developer exista tras restaurar un respaldo antiguo.
     *
     * @param  array<string, mixed>  $developerSnapshot
     */
    private function executeSqlDump(string $sql, array $developerSnapshot): int
    {
        $pdo = DB::connection()->getPdo();
        $statements = $this->splitSqlStatements($sql);
        $executed = 0;

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0;');

        try {
            foreach ($statements as $statement) {
                $pdo->exec($statement);
                $executed++;
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1;');
        }

        // Garantizar que exista el usuario Developer si se restauró un respaldo previo a la creación del rol
        $developerExists = User::query()
            ->where('role', UserRole::Developer->value)
            ->exists();

        if (! $developerExists && isset($developerSnapshot['email'], $developerSnapshot['password'])) {
            DB::table('users')->updateOrInsert(
                ['email' => (string) $developerSnapshot['email']],
                [
                    'name' => (string) ($developerSnapshot['name'] ?? 'Developer IZIPrime'),
                    'password' => (string) $developerSnapshot['password'],
                    'role' => UserRole::Developer->value,
                    'is_active' => 1,
                    'locker_code' => null,
                    'client_type_id' => null,
                    'updated_at' => now(),
                    'created_at' => $developerSnapshot['created_at'] ?? now(),
                ],
            );
        }

        return $executed;
    }

    /**
     * Divide un archivo `.sql` en sentencias individuales ignorando comentarios y `;` dentro de literales.
     *
     * @return list<string>
     */
    public function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $length = strlen($sql);
        $inSingleQuote = false;
        $inBacktick = false;
        $i = 0;

        while ($i < $length) {
            $char = $sql[$i];
            $next = ($i + 1 < $length) ? $sql[$i + 1] : '';

            // Ignorar comentarios de línea `-- ...` fuera de cadenas
            if (! $inSingleQuote && ! $inBacktick && $char === '-' && $next === '-') {
                $newlinePos = strpos($sql, "\n", $i);
                if ($newlinePos === false) {
                    break;
                }
                $i = $newlinePos + 1;
                continue;
            }

            if ($char === "'" && ! $inBacktick) {
                $escaped = false;
                $bs = $i - 1;
                while ($bs >= 0 && $sql[$bs] === '\\') {
                    $escaped = ! $escaped;
                    $bs--;
                }

                if (! $escaped) {
                    if ($inSingleQuote && $next === "'") {
                        $buffer .= "''";
                        $i += 2;
                        continue;
                    }
                    $inSingleQuote = ! $inSingleQuote;
                }
            } elseif ($char === '`' && ! $inSingleQuote) {
                $inBacktick = ! $inBacktick;
            }

            if ($char === ';' && ! $inSingleQuote && ! $inBacktick) {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
                $i++;
                continue;
            }

            $buffer .= $char;
            $i++;
        }

        $remaining = trim($buffer);
        if ($remaining !== '') {
            $statements[] = $remaining;
        }

        return $statements;
    }

    /**
     * @return list<array{real_path: string, zip_path: string, size: int}>
     */
    private function collectUploadableFiles(): array
    {
        $collected = [];

        $roots = [
            'files/public' => storage_path('app/public'),
            'files/private' => storage_path('app/private'),
        ];

        foreach ($roots as $zipPrefix => $baseDir) {
            if (! File::isDirectory($baseDir)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($baseDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY,
            );

            /** @var SplFileInfo $fileInfo */
            foreach ($iterator as $fileInfo) {
                if (! $fileInfo->isFile() || $fileInfo->isLink()) {
                    continue;
                }

                $filename = $fileInfo->getFilename();
                if (in_array($filename, self::EXCLUDED_FILENAMES, true)) {
                    continue;
                }

                $realPath = $fileInfo->getPathname();
                $relative = ltrim(str_replace('\\', '/', substr($realPath, strlen($baseDir))), '/');

                if ($zipPrefix === 'files/private') {
                    $firstSegment = explode('/', $relative)[0] ?? '';
                    if (in_array($firstSegment, self::EXCLUDED_PRIVATE_ROOTS, true)) {
                        continue;
                    }
                }

                $collected[] = [
                    'real_path' => $realPath,
                    'zip_path' => "{$zipPrefix}/{$relative}",
                    'size' => (int) $fileInfo->getSize(),
                ];
            }
        }

        return $collected;
    }

    private function extractFilesFromZip(ZipArchive $zip): int
    {
        $restored = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = str_replace('\\', '/', (string) $zip->getNameIndex($i));

            if (str_ends_with($entryName, '/')) {
                continue;
            }

            $targetBase = null;
            $relativePath = null;

            if (str_starts_with($entryName, 'files/public/')) {
                $targetBase = storage_path('app/public');
                $relativePath = substr($entryName, strlen('files/public/'));
            } elseif (str_starts_with($entryName, 'files/private/')) {
                $targetBase = storage_path('app/private');
                $relativePath = substr($entryName, strlen('files/private/'));
            } else {
                continue;
            }

            if ($relativePath === '' || str_contains($relativePath, '..') || str_starts_with($relativePath, '/')) {
                continue;
            }

            $firstSeg = explode('/', $relativePath)[0] ?? '';
            if ($targetBase === storage_path('app/private') && in_array($firstSeg, self::EXCLUDED_PRIVATE_ROOTS, true)) {
                continue;
            }

            $content = $zip->getFromIndex($i);
            if (! is_string($content)) {
                continue;
            }

            $destination = $targetBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            $parentDir = dirname($destination);

            if (! File::isDirectory($parentDir)) {
                File::makeDirectory($parentDir, 0755, true);
            }

            File::put($destination, $content);
            $restored++;
        }

        return $restored;
    }

    /**
     * @throws ValidationException
     */
    private function resolveSafeBackupPath(string $filename): string
    {
        $clean = basename(trim($filename));
        if ($clean === '' || $clean !== trim($filename) || ! preg_match('/^[a-zA-Z0-9._-]+\.zip$/', $clean)) {
            throw ValidationException::withMessages([
                'filename' => 'Nombre de archivo de respaldo no válido.',
            ]);
        }

        $fullPath = $this->backupsDirectory() . DIRECTORY_SEPARATOR . $clean;
        if (! is_file($fullPath)) {
            throw ValidationException::withMessages([
                'filename' => 'El archivo de respaldo seleccionado no existe.',
            ]);
        }

        return $fullPath;
    }

    /**
     * @return array<string, mixed>
     */
    private function readManifestFromZip(string $zipPath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            return [];
        }

        $raw = $zip->getFromName('manifest.json');
        $zip->close();

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            'database' => 'Solo Base de Datos',
            'files' => 'Solo Archivos',
            default => 'Completo (BD + Archivos)',
        };
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / (1024 ** $power);

        return number_format($value, $power === 0 ? 0 : 2, '.', ',') . ' ' . $units[$power];
    }
}
