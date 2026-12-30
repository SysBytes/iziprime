<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'street',
        'suite_prefix',
        'city',
        'state',
        'zip_code',
        'country',
        'phone',
        'receiving_hours',
        'is_default',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public static function resolveDefault(): ?self
    {
        return self::query()
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
    }

    public function shortLabel(): string
    {
        return "{$this->code} · {$this->city}";
    }

    public function locationLabel(): string
    {
        return "{$this->name} ({$this->city}, {$this->state})";
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    public function clientTypes(): HasMany
    {
        return $this->hasMany(ClientType::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
