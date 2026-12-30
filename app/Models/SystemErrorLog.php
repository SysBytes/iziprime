<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemErrorLog extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'status_code',
        'exception_class',
        'message',
        'file',
        'line',
        'trace',
        'method',
        'url',
        'ip_address',
        'user_agent',
        'user_id',
        'context',
        'is_resolved',
        'resolved_at',
        'occurred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'line' => 'integer',
            'context' => 'array',
            'is_resolved' => 'boolean',
            'resolved_at' => 'datetime',
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->where('is_resolved', false);
    }

    public function scopeResolved(Builder $query): Builder
    {
        return $query->where('is_resolved', true);
    }

    public function shortLocation(): string
    {
        if (blank($this->file)) {
            return '—';
        }

        $base = basename((string) $this->file);

        return $this->line !== null ? "{$base}:{$this->line}" : $base;
    }
}
