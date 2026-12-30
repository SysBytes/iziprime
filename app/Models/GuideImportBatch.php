<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuideImportBatch extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'warehouse_id',
        'imported_by',
        'original_filename',
        'detected_format',
        'default_rate_per_lb_usd',
        'trm_cop',
        'total_rows',
        'imported_count',
        'duplicate_count',
        'skipped_count',
        'total_weight_lb',
        'total_usd',
        'total_cop',
        'imported_items',
        'novelties',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_rate_per_lb_usd' => 'decimal:2',
            'trm_cop' => 'decimal:2',
            'total_rows' => 'integer',
            'imported_count' => 'integer',
            'duplicate_count' => 'integer',
            'skipped_count' => 'integer',
            'total_weight_lb' => 'decimal:2',
            'total_usd' => 'decimal:2',
            'total_cop' => 'decimal:2',
            'imported_items' => 'array',
            'novelties' => 'array',
        ];
    }

    public function formatLabel(): string
    {
        return match ($this->detected_format) {
            'html_xls' => 'HTML (.xls)',
            'xml_xls' => 'XML Excel (.xls)',
            'biff8_xls' => 'Excel 97-2003 (.xls)',
            'xlsx' => 'Excel (.xlsx)',
            'csv' => 'CSV / Texto (.csv)',
            default => strtoupper($this->detected_format),
        };
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function scopeForWarehouse(Builder $query, ?int $warehouseId): Builder
    {
        if ($warehouseId === null) {
            return $query;
        }

        return $query->where('warehouse_id', $warehouseId);
    }
}
