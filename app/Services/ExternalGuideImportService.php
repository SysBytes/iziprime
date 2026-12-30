<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\ParsedGuidesPreview;
use App\Enums\ImportRowStatus;
use App\Enums\LogisticsStatus;
use App\Enums\UserRole;
use App\Models\ClientType;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Imports\SpreadsheetRowsExtractor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ExternalGuideImportService
{
    private const array IGNORED_HEADERS = [
        'total', 'otros', 'dessta',
        'rem telefono', 'remtelefono', 'telefono remitente', 'tel remitente', 'sender phone', 'shipper phone',
    ];

    /**
     * Sinónimos normalizados para detección exacta y flexible de columnas de ControlBox y otros sistemas externos.
     *
     * Columnas nativas ControlBox:
     * nrogui | fec_recibo | total (ignorado) | peso_real | otros (ignorado) | nropaq | rem_nombre | rem_telefono (ignorado) | des_nombre | des_telefono | dessta (ignorado)
     *
     * @var array<string, list<string>>
     */
    private const array COLUMN_SYNONYMS = [
        'tracking_number' => [
            'nrogui', 'nro gui', 'numgui', 'codgui',
            'guia', 'nro guia', 'no guia', 'num guia', 'numero guia', 'numero de guia',
            'tracking', 'tracking number', 'nro tracking', 'codigo', 'awb', 'hawb', 'wr', 'guia externa',
        ],
        'received_at' => [
            'fec recibo', 'fecrecibo', 'fec recepcion', 'fec ingreso', 'f recibo',
            'fecha', 'fecha recibo', 'fecha de recibo', 'fecha recepcion', 'fecha de recepcion',
            'fecha ingreso', 'recibo', 'recibido', 'received', 'received at', 'received date', 'date',
        ],
        'weight_lb' => [
            'peso real', 'pesoreal', 'peso', 'peso lb', 'peso lbs', 'libras', 'peso en libras',
            'peso facturable', 'weight', 'weight lb', 'weight lbs', 'lbs', 'lb',
        ],
        'boxes_count' => [
            'nropaq', 'nro paq', 'numpaq', 'cantpaq',
            'cajas', 'nro cajas', 'no cajas', 'num cajas', 'numero de cajas',
            'paquetes', 'nro paquetes', 'numero de paquetes', 'piezas', 'bultos', 'unidades',
            'cantidad', 'boxes', 'pieces', 'packages', 'qty',
        ],
        'sender_name' => [
            'rem nombre', 'remnombre', 'nombre remitente', 'remitente', 'comercio', 'tienda',
            'empresa remitente', 'proveedor', 'origen', 'vendedor', 'sender', 'shipper', 'store', 'merchant',
        ],
        'carrier' => [
            'transportadora', 'carrier', 'courier', 'mensajeria', 'empresa transportadora',
        ],
        'recipient_name' => [
            'des nombre', 'desnombre', 'nombre destinatario', 'destinatario', 'cliente',
            'nombre cliente', 'nombre del cliente', 'consignatario', 'recipient', 'consignee', 'customer',
        ],
        'locker_code' => [
            'casillero', 'codigo casillero', 'nro casillero', 'suite', 'locker', 'locker code', 'po box', 'cuenta',
        ],
        'phone' => [
            'des telefono', 'destelefono', 'telefono destinatario', 'tel destinatario', 'telefono cliente',
            'telefono', 'celular', 'movil', 'whatsapp', 'tel', 'phone', 'mobile',
        ],
        'content_description' => [
            'contenido', 'descripcion', 'detalle', 'articulos', 'observaciones', 'notas', 'description', 'content',
        ],
    ];

    /**
     * Prefijos IATA/ciudad usados por ControlBox al inicio de `nrogui` (ej. BOG0168108039 -> Bogotá D.C.).
     *
     * @var array<string, string>
     */
    private const array GUIDE_CITY_PREFIXES = [
        'BOG' => 'Bogotá D.C.',
        'MDE' => 'Medellín',
        'BAQ' => 'Barranquilla',
        'CLO' => 'Cali',
        'RCH' => 'Riohacha',
        'GIR' => 'Girardot',
        'CTG' => 'Cartagena',
        'BGA' => 'Bucaramanga',
        'PEI' => 'Pereira',
        'SMR' => 'Santa Marta',
        'CUC' => 'Cúcuta',
        'MZL' => 'Manizales',
        'AXM' => 'Armenia',
        'IBE' => 'Ibagué',
        'VVC' => 'Villavicencio',
        'NVA' => 'Neiva',
        'PSO' => 'Pasto',
        'MTR' => 'Montería',
        'VUP' => 'Valledupar',
        'SIN' => 'Sincelejo',
        'PPN' => 'Popayán',
        'TUN' => 'Tunja',
    ];

    /**
     * Etiquetas de agencia/intermediario que suelen venir al final de `des_nombre` en ControlBox.
     *
     * @var list<string>
     */
    private const array TRAILING_AGENCY_TAGS = [
        'izi', 'iziprime', 'astro', 'astrobox', 'linkbox', 'ab', 'cb', 'controlbox',
    ];

    public function __construct(
        private readonly SpreadsheetRowsExtractor $extractor,
        private readonly LiquidationCalculatorService $calculatorService,
    ) {}

    /**
     * Lee, normaliza, sugiere clientes y precalcula costos desde exportaciones de ControlBox (.xls HTML / .xlsx) u otros reportes.
     *
     * @throws ValidationException
     */
    public function parseFile(
        string $filePath,
        string $originalFilename,
        float $defaultRatePerLbUsd,
        float $trmCop,
    ): ParsedGuidesPreview {
        try {
            $extracted = $this->extractor->extract($filePath);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'uploadedFile' => 'No se pudo procesar el archivo: ' . $exception->getMessage(),
            ]);
        }

        $rawRows = $extracted['rows'];
        if (count($rawRows) < 2) {
            throw ValidationException::withMessages([
                'uploadedFile' => 'El archivo no contiene encabezados y filas de guías válidas para importar.',
            ]);
        }

        [$headerRowIndex, $columnMap, $detectedColumns] = $this->detectHeaderAndColumnMap($rawRows);

        if (! isset($columnMap['tracking_number'])) {
            throw ValidationException::withMessages([
                'uploadedFile' => 'No se encontró la columna de Guía / Tracking (ej. nrogui) en el archivo. Verifica los encabezados.',
            ]);
        }

        /** @var Collection<int, User> $activeClients */
        $activeClients = User::query()
            ->clientes()
            ->active()
            ->get(['id', 'name', 'email', 'locker_code', 'phone']);

        $dataRows = array_slice($rawRows, $headerRowIndex + 1);
        $candidateTrackings = [];

        foreach ($dataRows as $cells) {
            $rawGuide = $this->cellAt($cells, $columnMap['tracking_number'] ?? null);
            $normalizedGuide = $this->normalizeTracking($rawGuide);
            if ($normalizedGuide !== '' && ! $this->isSummaryFooterRow($cells)) {
                $candidateTrackings[] = $normalizedGuide;
            }
        }

        $uniqueTrackings = array_values(array_unique($candidateTrackings));

        $existingPackagesByTracking = $this->findExistingPackagesMap($uniqueTrackings);
        $activePrealertsByTracking = $this->findActivePrealertsMap($uniqueTrackings);
        $clientLookup = $this->buildClientLookupIndex($activeClients);

        $seenInFile = [];
        $normalizedRows = [];
        $warnings = [];

        foreach ($dataRows as $offset => $cells) {
            if ($this->isSummaryFooterRow($cells)) {
                continue;
            }

            $rawTracking = $this->cellAt($cells, $columnMap['tracking_number'] ?? null);
            $tracking = $this->normalizeTracking($rawTracking);

            $rawRecipient = $this->cellAt($cells, $columnMap['recipient_name'] ?? null);
            $rawSender = $this->cellAt($cells, $columnMap['sender_name'] ?? null);
            $rawWeight = $this->cellAt($cells, $columnMap['weight_lb'] ?? null);

            if ($tracking === '' && $rawRecipient === '' && $rawSender === '' && $rawWeight === '') {
                continue;
            }

            $fileLineNumber = $headerRowIndex + $offset + 2;

            $isDuplicateInFile = false;
            if ($tracking !== '') {
                if (isset($seenInFile[$tracking])) {
                    $isDuplicateInFile = true;
                } else {
                    $seenInFile[$tracking] = $fileLineNumber;
                }
            }

            $existingPackageInfo = $tracking !== '' ? ($existingPackagesByTracking[$tracking] ?? null) : null;
            $matchedPrealert = $tracking !== '' ? ($activePrealertsByTracking[$tracking] ?? null) : null;

            $rawLocker = $this->cellAt($cells, $columnMap['locker_code'] ?? null);
            $sanitizedPhone = $this->sanitizeExternalPhone($this->cellAt($cells, $columnMap['phone'] ?? null));

            $clientMatch = $this->detectOrSuggestClient(
                rawLocker: $rawLocker,
                rawRecipient: $rawRecipient,
                rawPhone: $sanitizedPhone,
                matchedPrealert: $matchedPrealert,
                lookup: $clientLookup,
            );

            $weightLb = $this->parseDecimal($rawWeight) ?? 0.0;
            $boxesCount = max(1, (int) round($this->parseDecimal($this->cellAt($cells, $columnMap['boxes_count'] ?? null)) ?? 1));
            $rateUsd = max(0.0, $defaultRatePerLbUsd);

            [$receivedDisplay, $receivedIso] = $this->parseDateAndTimestamp(
                $this->cellAt($cells, $columnMap['received_at'] ?? null),
            );

            $carrier = $this->cellAt($cells, $columnMap['carrier'] ?? null);
            $contentDescription = $this->sanitizeContentDescription(
                $this->cellAt($cells, $columnMap['content_description'] ?? null),
            );
            $destinationCityCo = $this->extractDestinationCityFromGuide($tracking);
            $cleanRecipientDisplay = $this->cleanRecipientDisplayName($rawRecipient);
            $recipientGroupKey = $this->buildRecipientGroupKey($rawRecipient, $sanitizedPhone);

            $row = [
                'line_number' => $fileLineNumber,
                'include' => true,
                'tracking_number' => $tracking,
                'received_at' => $receivedDisplay,
                'received_at_iso' => $receivedIso,
                'destination_city_co' => $destinationCityCo,
                'boxes_count' => $boxesCount,
                'weight_lb' => number_format($weightLb, 2, '.', ''),
                'sender_name' => $rawSender !== '' ? $rawSender : ($matchedPrealert?->store_name ?? ''),
                'carrier' => $carrier !== '' ? $carrier : ($matchedPrealert?->carrier ?? ''),
                'external_recipient' => $rawRecipient,
                'clean_recipient_name' => $cleanRecipientDisplay,
                'recipient_group_key' => $recipientGroupKey,
                'external_locker' => $rawLocker,
                'external_phone' => $sanitizedPhone,
                'content_description' => $contentDescription !== '' ? $contentDescription : ($matchedPrealert?->item_description ?? ''),
                'client_id' => $clientMatch['client_id'],
                'client_confirmed' => $clientMatch['confirmed'],
                'match_reason' => $clientMatch['reason'],
                'prealert_id' => $matchedPrealert?->getKey(),
                'rate_per_lb_usd' => number_format($rateUsd, 2, '.', ''),
                'insurance_usd' => '0.00',
                'repack_usd' => '0.00',
                'reshipping_usd' => '0.00',
                'duplicate_in_db' => $existingPackageInfo !== null,
                'duplicate_db_detail' => $existingPackageInfo,
                'duplicate_in_file' => $isDuplicateInFile,
                'freight_usd' => '0.00',
                'total_usd' => '0.00',
                'total_cop' => 0,
                'status' => ImportRowStatus::Ready->value,
                'status_label' => ImportRowStatus::Ready->label(),
                'severity' => ImportRowStatus::Ready->severity(),
                'attention_note' => null,
            ];

            $evaluated = $this->recalculateRow($row, $trmCop);

            if ($evaluated['duplicate_in_db'] || $evaluated['duplicate_in_file']) {
                $evaluated['include'] = false;
            }

            $normalizedRows[] = $evaluated;
        }

        if ($normalizedRows === []) {
            throw ValidationException::withMessages([
                'uploadedFile' => 'No se encontraron filas de datos válidas después de la fila de encabezados.',
            ]);
        }

        if (! isset($columnMap['weight_lb'])) {
            $warnings[] = 'No se detectó columna de peso en el archivo; ingresa el peso en libras directamente en la tabla antes de importar.';
        }

        return new ParsedGuidesPreview(
            originalFilename: $originalFilename,
            detectedFormat: $extracted['format'],
            rows: $normalizedRows,
            detectedColumns: $detectedColumns,
            warnings: $warnings,
        );
    }

    /**
     * Recalcula montos USD/COP y estado semántico de atención para una fila editada en línea.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function recalculateRow(array $row, float $trmCop): array
    {
        $boxes = max(1, (int) round($this->parseDecimal((string) ($row['boxes_count'] ?? '1')) ?? 1));
        $weight = round(max(0.0, $this->parseDecimal((string) ($row['weight_lb'] ?? '0')) ?? 0.0), 2);
        $rate = round(max(0.0, $this->parseDecimal((string) ($row['rate_per_lb_usd'] ?? '0')) ?? 0.0), 2);
        $insurance = round(max(0.0, $this->parseDecimal((string) ($row['insurance_usd'] ?? '0')) ?? 0.0), 2);
        $repack = round(max(0.0, $this->parseDecimal((string) ($row['repack_usd'] ?? '0')) ?? 0.0), 2);
        $reshipping = round(max(0.0, $this->parseDecimal((string) ($row['reshipping_usd'] ?? '0')) ?? 0.0), 2);

        $calculation = $this->calculatorService->calculate(
            boxesCount: $boxes,
            totalWeightLb: $weight,
            ratePerLbUsd: $rate,
            insuranceUsd: $insurance,
            repackUsd: $repack,
            reshippingUsd: $reshipping,
            trmCop: $trmCop,
        );

        $row['boxes_count'] = $boxes;
        $row['weight_lb'] = number_format($weight, 2, '.', '');
        $row['rate_per_lb_usd'] = number_format($rate, 2, '.', '');
        $row['insurance_usd'] = number_format($insurance, 2, '.', '');
        $row['repack_usd'] = number_format($repack, 2, '.', '');
        $row['reshipping_usd'] = number_format($reshipping, 2, '.', '');
        $row['freight_usd'] = number_format($calculation->freightUsd, 2, '.', '');
        $row['total_usd'] = number_format($calculation->totalUsd, 2, '.', '');
        $row['total_cop'] = $calculation->totalCop;

        [$status, $note] = $this->evaluateRowStatus($row, $weight);

        $row['status'] = $status->value;
        $row['status_label'] = $status->label();
        $row['severity'] = $status->severity();
        $row['attention_note'] = $note;

        return $row;
    }

    /**
     * Asigna y confirma un cliente en la fila indicada y propaga automáticamente la selección
     * a las demás filas aún pendientes que pertenezcan al mismo destinatario del archivo (ej. 10 guías del mismo cliente en ControlBox).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, propagated_count: int}
     */
    public function assignClientAndPropagate(
        array $rows,
        int $sourceIndex,
        ?int $clientId,
        float $trmCop,
    ): array {
        if (! isset($rows[$sourceIndex])) {
            return ['rows' => $rows, 'propagated_count' => 0];
        }

        $rows[$sourceIndex]['client_id'] = $clientId;
        $rows[$sourceIndex]['client_confirmed'] = $clientId !== null;
        $rows[$sourceIndex] = $this->recalculateRow($rows[$sourceIndex], $trmCop);

        $propagated = 0;
        $groupKey = (string) ($rows[$sourceIndex]['recipient_group_key'] ?? '');

        if ($clientId !== null && $groupKey !== '') {
            foreach ($rows as $idx => $candidate) {
                if ($idx === $sourceIndex) {
                    continue;
                }

                $isDuplicate = ! empty($candidate['duplicate_in_db']) || ! empty($candidate['duplicate_in_file']);
                if ($isDuplicate) {
                    continue;
                }

                $sameRecipient = ((string) ($candidate['recipient_group_key'] ?? '')) === $groupKey;
                $stillPendingClient = empty($candidate['client_id']) || empty($candidate['client_confirmed']);

                if ($sameRecipient && $stillPendingClient) {
                    $candidate['client_id'] = $clientId;
                    $candidate['client_confirmed'] = true;
                    $candidate['match_reason'] = 'Asignado en lote por mismo destinatario';
                    $rows[$idx] = $this->recalculateRow($candidate, $trmCop);
                    $propagated++;
                }
            }
        }

        return [
            'rows' => $rows,
            'propagated_count' => $propagated,
        ];
    }

    /**
     * Crea un nuevo cliente con su casillero único IZP-XXXX dentro de DB::transaction
     * para vincularlo sin salir de la mesa de importación rápida.
     *
     * @param  array{
     *     name: string,
     *     email: string,
     *     phone?: ?string,
     *     city_co?: ?string,
     *     address_co?: ?string,
     *     client_type_id?: ?int
     * }  $attributes
     */
    public function createQuickClient(array $attributes): User
    {
        return DB::transaction(static function () use ($attributes): User {
            $clientTypeId = $attributes['client_type_id'] ?? ClientType::resolveDefault()?->getKey();

            return User::query()->create([
                'name' => trim($attributes['name']),
                'email' => Str::lower(trim($attributes['email'])),
                'password' => Str::password(16),
                'role' => UserRole::Cliente,
                'client_type_id' => $clientTypeId,
                'phone' => filled($attributes['phone'] ?? null) ? trim((string) $attributes['phone']) : null,
                'city_co' => filled($attributes['city_co'] ?? null) ? trim((string) $attributes['city_co']) : null,
                'address_co' => filled($attributes['address_co'] ?? null) ? trim((string) $attributes['address_co']) : null,
                'is_active' => true,
            ]);
        });
    }

    /**
     * Genera una plantilla de ejemplo con la estructura HTML .xls idéntica a la exportación real de ControlBox.
     */
    public function sampleHtmlXlsContent(): string
    {
        $stampOne = now()->format('m/d/Y h:i:s A');
        $stampTwo = now()->subMinutes(5)->format('m/d/Y h:i:s A');

        return <<<HTML
<table>
<tr>
<th style="border:thin silver solid">nrogui</th>
<th style="border:thin silver solid">fec_recibo</th>
<th style="border:thin silver solid">total</th>
<th style="border:thin silver solid">peso_real</th>
<th style="border:thin silver solid">otros</th>
<th style="border:thin silver solid">nropaq</th>
<th style="border:thin silver solid">rem_nombre</th>
<th style="border:thin silver solid">rem_telefono</th>
<th style="border:thin silver solid">des_nombre</th>
<th style="border:thin silver solid">des_telefono</th>
<th style="border:thin silver solid">dessta</th>
</tr>
<tr>
<td style="border:thin silver solid">BOG0168109001</td>
<td style="border:thin silver solid">{$stampOne}</td>
<td style="border:thin silver solid" align="right">61</td>
<td style="border:thin silver solid" align="right">14</td>
<td style="border:thin silver solid" align="right">0</td>
<td style="border:thin silver solid" align="right">1</td>
<td style="border:thin silver solid">AMAZON</td>
<td style="border:thin silver solid">3058903445</td>
<td style="border:thin silver solid">CLIENTE DEMO IZP-0001</td>
<td style="border:thin silver solid">3001234567</td>
<td style="border:thin silver solid">&nbsp;</td>
</tr>
<tr>
<td style="border:thin silver solid">MDE0168109002</td>
<td style="border:thin silver solid">{$stampTwo}</td>
<td style="border:thin silver solid" align="right">42.9</td>
<td style="border:thin silver solid" align="right">22</td>
<td style="border:thin silver solid" align="right">0</td>
<td style="border:thin silver solid" align="right">1</td>
<td style="border:thin silver solid">WALMART</td>
<td style="border:thin silver solid">000000000</td>
<td style="border:thin silver solid">CLIENTE SIN CASILLERO</td>
<td style="border:thin silver solid">00000000</td>
<td style="border:thin silver solid">&nbsp;</td>
</tr>
</table>
HTML;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: ImportRowStatus, 1: ?string}
     */
    private function evaluateRowStatus(array $row, float $weight): array
    {
        if (! empty($row['duplicate_in_db'])) {
            return [
                ImportRowStatus::DuplicateInDatabase,
                (string) ($row['duplicate_db_detail'] ?? 'Esta guía ya está registrada en base de datos.'),
            ];
        }

        if (! empty($row['duplicate_in_file'])) {
            return [
                ImportRowStatus::DuplicateInFile,
                'El número de guía aparece repetido dentro del mismo archivo.',
            ];
        }

        $tracking = trim((string) ($row['tracking_number'] ?? ''));
        if ($tracking === '' || strlen($tracking) < 4) {
            return [
                ImportRowStatus::IncompleteData,
                'Falta un número de guía válido (mínimo 4 caracteres).',
            ];
        }

        if ($weight <= 0) {
            return [
                ImportRowStatus::IncompleteData,
                'Ingresa un peso real mayor a 0.00 lb.',
            ];
        }

        $clientId = $row['client_id'] ?? null;
        if (empty($clientId)) {
            return [
                ImportRowStatus::MissingClient,
                'Selecciona o crea el cliente propietario de esta guía.',
            ];
        }

        if (empty($row['client_confirmed'])) {
            $reason = (string) ($row['match_reason'] ?? 'Sugerencia automática');

            return [
                ImportRowStatus::NeedsClientConfirmation,
                "{$reason} — confirma si el cliente sugerido es correcto.",
            ];
        }

        return [ImportRowStatus::Ready, null];
    }

    /**
     * Mapea encabezados en dos pasadas (primero coincidencias exactas en toda la fila,
     * luego coincidencias parciales solo en columnas restantes) evitando colisiones como `rem_nombre` vs `des_nombre`.
     *
     * @param  list<list<string>>  $rawRows
     * @return array{0: int, 1: array<string, int>, 2: array<string, string>}
     */
    private function detectHeaderAndColumnMap(array $rawRows): array
    {
        $maxScan = min(15, count($rawRows));
        $bestIndex = 0;
        $bestMap = [];
        $bestLabels = [];
        $bestScore = -1;

        for ($r = 0; $r < $maxScan; $r++) {
            $map = [];
            $labels = [];
            $unmatchedColumns = [];

            // Pasada 1: coincidencias exactas
            foreach ($rawRows[$r] as $colIndex => $rawHeader) {
                $normalizedHeader = $this->normalizeHeaderToken($rawHeader);
                if ($normalizedHeader === '' || in_array($normalizedHeader, self::IGNORED_HEADERS, true)) {
                    continue;
                }

                $exactCanonical = $this->matchExactCanonicalColumn($normalizedHeader);
                if ($exactCanonical !== null && ! isset($map[$exactCanonical])) {
                    $map[$exactCanonical] = $colIndex;
                    $labels[$exactCanonical] = $rawHeader;
                } else {
                    $unmatchedColumns[$colIndex] = [
                        'raw' => $rawHeader,
                        'normalized' => $normalizedHeader,
                    ];
                }
            }

            // Pasada 2: coincidencias por subcadena únicamente para columnas aún sin asignar
            foreach ($unmatchedColumns as $colIndex => $headerInfo) {
                $partialCanonical = $this->matchPartialCanonicalColumn($headerInfo['normalized'], $map);
                if ($partialCanonical !== null && ! isset($map[$partialCanonical])) {
                    $map[$partialCanonical] = $colIndex;
                    $labels[$partialCanonical] = $headerInfo['raw'];
                }
            }

            $score = count($map) + (isset($map['tracking_number']) ? 5 : 0);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestIndex = $r;
                $bestMap = $map;
                $bestLabels = $labels;
            }
        }

        return [$bestIndex, $bestMap, $bestLabels];
    }

    private function matchExactCanonicalColumn(string $header): ?string
    {
        if ($header === 'nombre') {
            return 'recipient_name';
        }

        foreach (self::COLUMN_SYNONYMS as $canonical => $synonyms) {
            foreach ($synonyms as $synonym) {
                if ($header === $synonym) {
                    return $canonical;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $alreadyMapped
     */
    private function matchPartialCanonicalColumn(string $header, array $alreadyMapped): ?string
    {
        $startsWithRem = str_starts_with($header, 'rem ');

        foreach (self::COLUMN_SYNONYMS as $canonical => $synonyms) {
            if (isset($alreadyMapped[$canonical])) {
                continue;
            }

            // Nunca asociar columnas del remitente (`rem_*`) al destinatario o teléfono del cliente
            if ($startsWithRem && in_array($canonical, ['recipient_name', 'phone'], true)) {
                continue;
            }

            foreach ($synonyms as $synonym) {
                if (strlen($synonym) >= 4 && str_contains($header, $synonym)) {
                    return $canonical;
                }
            }
        }

        return null;
    }

    private function normalizeHeaderToken(string $raw): string
    {
        $ascii = Str::lower(Str::ascii($raw));
        $cleaned = preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? $ascii;

        return trim($cleaned);
    }

    private function normalizeTracking(string $raw): string
    {
        $upper = strtoupper(trim($raw));
        $compact = preg_replace('/\s+/', '', $upper) ?? $upper;

        return preg_replace('/[^A-Z0-9\-_]/', '', $compact) ?? '';
    }

    private function extractDestinationCityFromGuide(string $tracking): ?string
    {
        if (preg_match('/^([A-Z]{3})\d{5,}$/', $tracking, $matches) === 1) {
            return self::GUIDE_CITY_PREFIXES[$matches[1]] ?? null;
        }

        return null;
    }

    private function sanitizeContentDescription(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        if (Str::lower(Str::ascii($trimmed)) === 'editar guias') {
            return '';
        }

        return $trimmed;
    }

    /**
     * Descarta teléfonos comodín compuestos solo por ceros en ControlBox (`00000000`, `0000000000000000`, `0`).
     */
    private function sanitizeExternalPhone(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        if ($digits === '' || preg_match('/^0+$/', $digits) === 1) {
            return '';
        }

        return $trimmed;
    }

    /**
     * Limpia el nombre del destinatario eliminando sufijos de agencia (`/ ASTRO`, `/ LINKBOX`, `IZI`) y códigos numéricos (`007431`).
     */
    private function cleanRecipientDisplayName(string $rawRecipient): string
    {
        $withoutSlashSuffix = preg_replace('/\/.*$/u', '', $rawRecipient) ?? $rawRecipient;
        $withoutLocker = preg_replace('/\bIZP[\-\s]*\d+\b/iu', '', $withoutSlashSuffix) ?? $withoutSlashSuffix;
        $withoutNumbers = preg_replace('/\b\d+\b/u', '', $withoutLocker) ?? $withoutLocker;
        $normalizedSpaces = trim(preg_replace('/\s+/u', ' ', $withoutNumbers) ?? $withoutNumbers);

        if ($normalizedSpaces === '') {
            return '';
        }

        $parts = explode(' ', $normalizedSpaces);
        while (count($parts) > 2) {
            $lastAscii = Str::lower(Str::ascii((string) end($parts)));
            if (in_array($lastAscii, self::TRAILING_AGENCY_TAGS, true)) {
                array_pop($parts);
            } else {
                break;
            }
        }

        return Str::title(Str::lower(implode(' ', $parts)));
    }

    private function buildRecipientGroupKey(string $rawRecipient, string $sanitizedPhone): string
    {
        $cleanName = $this->normalizePersonName($this->cleanRecipientDisplayName($rawRecipient));
        $phoneKey = $this->normalizePhoneKey($sanitizedPhone);

        if ($cleanName === '' && $phoneKey === '') {
            return '';
        }

        return $cleanName . '|' . $phoneKey;
    }

    /**
     * @param  list<string>  $trackings
     * @return array<string, string>
     */
    private function findExistingPackagesMap(array $trackings): array
    {
        if ($trackings === []) {
            return [];
        }

        $existing = Package::query()
            ->with('user:id,name,locker_code')
            ->where(function ($query) use ($trackings): void {
                $query->whereIn('tracking_number', $trackings)
                    ->orWhereIn('secondary_tracking_number', $trackings)
                    ->orWhereIn('warehouse_code', $trackings);
            })
            ->get();

        $map = [];
        foreach ($existing as $pkg) {
            $owner = $pkg->user !== null ? "{$pkg->user->locker_code} · {$pkg->user->name}" : 'Sin asociar';
            $detail = "Ya existe como {$pkg->warehouse_code} ({$owner})";

            foreach ([$pkg->tracking_number, $pkg->secondary_tracking_number, $pkg->warehouse_code] as $key) {
                if (is_string($key) && $key !== '' && in_array($key, $trackings, true)) {
                    $map[$key] = $detail;
                }
            }
        }

        $existingShipments = Shipment::withTrashed()
            ->with('user:id,name,locker_code')
            ->where(static function ($query) use ($trackings): void {
                $query->whereIn('tracking_number', $trackings)
                    ->orWhereIn('secondary_tracking_number', $trackings)
                    ->orWhereIn('code', $trackings);
            })
            ->get();

        foreach ($existingShipments as $shp) {
            $owner = $shp->user !== null ? "{$shp->user->locker_code} · {$shp->user->name}" : 'Cliente';
            $detail = "Ya existe como despacho {$shp->code} ({$owner})";

            foreach ([$shp->tracking_number, $shp->secondary_tracking_number, $shp->code] as $key) {
                if (is_string($key) && $key !== '' && ! isset($map[$key]) && in_array($key, $trackings, true)) {
                    $map[$key] = $detail;
                }
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $trackings
     * @return array<string, Prealert>
     */
    private function findActivePrealertsMap(array $trackings): array
    {
        if ($trackings === []) {
            return [];
        }

        $prealerts = Prealert::query()
            ->whereIn('tracking_number', $trackings)
            ->where('status', LogisticsStatus::Prealertado->value)
            ->whereDoesntHave('package')
            ->get();

        $map = [];
        foreach ($prealerts as $prealert) {
            $map[$prealert->tracking_number] = $prealert;
        }

        return $map;
    }

    /**
     * @param  Collection<int, User>  $clients
     * @return array{
     *     by_locker: array<string, int>,
     *     by_locker_number: array<int, array{id: int, tokens: list<string>}>,
     *     by_phone: array<string, list<int>>,
     *     by_name: array<string, list<int>>,
     *     tokens: list<array{id: int, tokens: list<string>}>
     * }
     */
    private function buildClientLookupIndex(Collection $clients): array
    {
        $byLocker = [];
        $byLockerNumber = [];
        $byPhone = [];
        $byName = [];
        $tokens = [];

        foreach ($clients as $client) {
            $id = (int) $client->getKey();
            $normalizedName = $this->normalizePersonName($client->name);
            $nameTokens = $normalizedName !== ''
                ? array_values(array_filter(
                    explode(' ', $normalizedName),
                    static fn (string $t): bool => strlen($t) >= 3,
                ))
                : [];

            if (filled($client->locker_code)) {
                $normalizedLocker = strtoupper(str_replace([' ', '-'], '', (string) $client->locker_code));
                $byLocker[$normalizedLocker] = $id;

                if (preg_match('/(\d{1,6})$/', $normalizedLocker, $numMatch) === 1) {
                    $lockerInt = (int) $numMatch[1];
                    if ($lockerInt > 0) {
                        $byLockerNumber[$lockerInt] = ['id' => $id, 'tokens' => $nameTokens];
                    }
                }
            }

            $phoneKey = $this->normalizePhoneKey((string) ($client->phone ?? ''));
            if ($phoneKey !== '') {
                $byPhone[$phoneKey][] = $id;
            }

            if ($normalizedName !== '') {
                $byName[$normalizedName][] = $id;
                if ($nameTokens !== []) {
                    $tokens[] = ['id' => $id, 'tokens' => $nameTokens];
                }
            }
        }

        return [
            'by_locker' => $byLocker,
            'by_locker_number' => $byLockerNumber,
            'by_phone' => $byPhone,
            'by_name' => $byName,
            'tokens' => $tokens,
        ];
    }

    /**
     * @param  array{
     *     by_locker: array<string, int>,
     *     by_locker_number: array<int, array{id: int, tokens: list<string>}>,
     *     by_phone: array<string, list<int>>,
     *     by_name: array<string, list<int>>,
     *     tokens: list<array{id: int, tokens: list<string>}>
     * }  $lookup
     * @return array{client_id: ?int, confirmed: bool, reason: ?string}
     */
    private function detectOrSuggestClient(
        string $rawLocker,
        string $rawRecipient,
        string $rawPhone,
        ?Prealert $matchedPrealert,
        array $lookup,
    ): array {
        if ($matchedPrealert !== null) {
            return [
                'client_id' => (int) $matchedPrealert->user_id,
                'confirmed' => true,
                'reason' => 'Asociado por prealerta activa',
            ];
        }

        // 1. Casillero explícito IZP-XXXX en columna casillero o incrustado en el nombre del destinatario
        $lockerCandidate = $this->extractLockerCandidate($rawLocker . ' ' . $rawRecipient);
        if ($lockerCandidate !== null && isset($lookup['by_locker'][$lockerCandidate])) {
            return [
                'client_id' => $lookup['by_locker'][$lockerCandidate],
                'confirmed' => true,
                'reason' => 'Detectado por código de casillero',
            ];
        }

        // 2. Coincidencia única por teléfono real del destinatario (`des_telefono`)
        $phoneKey = $this->normalizePhoneKey($rawPhone);
        if ($phoneKey !== '' && isset($lookup['by_phone'][$phoneKey]) && count($lookup['by_phone'][$phoneKey]) === 1) {
            return [
                'client_id' => $lookup['by_phone'][$phoneKey][0],
                'confirmed' => false,
                'reason' => 'Sugerido por teléfono',
            ];
        }

        $cleanRecipient = $this->normalizePersonName($this->cleanRecipientDisplayName($rawRecipient));
        $recipientTokens = $cleanRecipient !== ''
            ? array_values(array_filter(
                explode(' ', $cleanRecipient),
                static fn (string $t): bool => strlen($t) >= 3,
            ))
            : [];

        // 3. Código numérico al final de `des_nombre` en ControlBox (ej. "GLORIA CODINZA 1578") validado con al menos 1 apellido/nombre
        if (preg_match('/\b0*(\d{1,6})\s*$/', trim($rawRecipient), $numMatches) === 1) {
            $trailingInt = (int) $numMatches[1];
            if ($trailingInt > 0 && isset($lookup['by_locker_number'][$trailingInt])) {
                $candidateEntry = $lookup['by_locker_number'][$trailingInt];
                if ($recipientTokens !== [] && count(array_intersect($recipientTokens, $candidateEntry['tokens'])) >= 1) {
                    return [
                        'client_id' => $candidateEntry['id'],
                        'confirmed' => false,
                        'reason' => 'Sugerido por número de casillero y nombre',
                    ];
                }
            }
        }

        // 4. Coincidencia por nombre limpio exacto o por tokens
        if ($cleanRecipient !== '') {
            if (isset($lookup['by_name'][$cleanRecipient]) && count($lookup['by_name'][$cleanRecipient]) === 1) {
                return [
                    'client_id' => $lookup['by_name'][$cleanRecipient][0],
                    'confirmed' => false,
                    'reason' => 'Sugerido por nombre',
                ];
            }

            if (count($recipientTokens) >= 2) {
                $bestClientId = null;
                $bestScore = 0;
                $tie = false;

                foreach ($lookup['tokens'] as $entry) {
                    $common = count(array_intersect($recipientTokens, $entry['tokens']));
                    if ($common >= 2) {
                        if ($common > $bestScore) {
                            $bestScore = $common;
                            $bestClientId = $entry['id'];
                            $tie = false;
                        } elseif ($common === $bestScore && $bestClientId !== $entry['id']) {
                            $tie = true;
                        }
                    }
                }

                if ($bestClientId !== null && ! $tie) {
                    return [
                        'client_id' => $bestClientId,
                        'confirmed' => false,
                        'reason' => 'Sugerido por coincidencia de nombre',
                    ];
                }
            }
        }

        return [
            'client_id' => null,
            'confirmed' => false,
            'reason' => null,
        ];
    }

    private function extractLockerCandidate(string $text): ?string
    {
        if (preg_match('/\b(IZP)[\-\s]*0*(\d{1,6})\b/i', $text, $matches) === 1) {
            return sprintf('IZP%04d', (int) $matches[2]);
        }

        return null;
    }

    private function normalizePhoneKey(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '' || preg_match('/^0+$/', $digits) === 1) {
            return '';
        }

        if (strlen($digits) > 10 && str_starts_with($digits, '57')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        return strlen($digits) >= 7 ? substr($digits, -10) : '';
    }

    private function normalizePersonName(string $name): string
    {
        $ascii = Str::lower(Str::ascii($name));
        $cleaned = preg_replace('/[^a-z\s]+/', ' ', $ascii) ?? $ascii;
        $cleaned = preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned;

        return trim($cleaned);
    }

    private function parseDecimal(string $raw): ?float
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $cleaned = preg_replace('/[^0-9,\.\-]/', '', $trimmed) ?? '';
        if ($cleaned === '' || $cleaned === '-') {
            return null;
        }

        $lastComma = strrpos($cleaned, ',');
        $lastDot = strrpos($cleaned, '.');

        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                // Formato europeo/latino: 1.250,50 -> 1250.50
                $cleaned = str_replace('.', '', $cleaned);
                $cleaned = str_replace(',', '.', $cleaned);
            } else {
                // Formato anglosajón: 1,250.50 -> 1250.50
                $cleaned = str_replace(',', '', $cleaned);
            }
        } elseif ($lastComma !== false) {
            $parts = explode(',', $cleaned);
            if (count($parts) === 2 && strlen($parts[1]) <= 2) {
                $cleaned = $parts[0] . '.' . $parts[1];
            } else {
                $cleaned = str_replace(',', '', $cleaned);
            }
        }

        return is_numeric($cleaned) ? round((float) $cleaned, 2) : null;
    }

    /**
     * Parsea fechas y marcas de tiempo de ControlBox (`12/16/2026 11:33:16 AM`), seriales de Excel y formatos latinos/ISO.
     *
     * @return array{0: string, 1: string} [displayDate, isoTimestamp]
     */
    private function parseDateAndTimestamp(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            $today = now()->format('Y-m-d');

            return [$today, $today];
        }

        if (is_numeric($trimmed) && (float) $trimmed > 25000 && (float) $trimmed < 70000) {
            // Fecha serial de Excel (base 1899-12-30), incluyendo fracción horaria
            $unix = (int) round(((float) $trimmed - 25569) * 86400);
            $dt = Carbon::createFromTimestampUTC($unix);

            return $this->formatParsedCarbon($dt);
        }

        $hasMeridiem = preg_match('/\b(AM|PM)\b/i', $trimmed) === 1;

        // ControlBox exporta `fec_recibo` en formato estadounidense MM/DD/YYYY h:mm:ss AM/PM
        $formats = $hasMeridiem
            ? [
                'm/d/Y g:i:s A', 'm/d/Y h:i:s A', 'm/d/Y g:i A', 'm/d/Y h:i A',
                'd/m/Y g:i:s A', 'd/m/Y h:i:s A', 'd/m/Y g:i A', 'd/m/Y h:i A',
                'Y-m-d g:i:s A', 'Y-m-d h:i:s A',
            ]
            : [
                'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d',
                'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y',
                'd-m-Y H:i:s', 'd-m-Y H:i', 'd-m-Y',
                'm/d/Y H:i:s', 'm/d/Y H:i', 'm/d/Y',
            ];

        foreach ($formats as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $trimmed);
                if ($parsed !== false && Carbon::getLastErrors()['warning_count'] === 0 && Carbon::getLastErrors()['error_count'] === 0) {
                    return $this->formatParsedCarbon($parsed);
                }
            } catch (Throwable) {
                continue;
            }
        }

        try {
            return $this->formatParsedCarbon(Carbon::parse($trimmed));
        } catch (Throwable) {
            $today = now()->format('Y-m-d');

            return [$today, $today];
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function formatParsedCarbon(Carbon $dt): array
    {
        if ($dt->format('H:i:s') === '00:00:00') {
            $day = $dt->format('Y-m-d');

            return [$day, $day];
        }

        return [
            $dt->format('Y-m-d H:i'),
            $dt->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param  list<string>  $cells
     */
    private function cellAt(array $cells, ?int $index): string
    {
        if ($index === null || ! array_key_exists($index, $cells)) {
            return '';
        }

        return trim($cells[$index]);
    }

    /**
     * @param  list<string>  $cells
     */
    private function isSummaryFooterRow(array $cells): bool
    {
        $nonEmpty = array_values(array_filter($cells, static fn (string $c): bool => $c !== ''));
        if ($nonEmpty === []) {
            return true;
        }

        $first = Str::lower(Str::ascii($nonEmpty[0]));

        return in_array($first, ['total', 'totales', 'subtotal', 'resumen'], true);
    }
}
