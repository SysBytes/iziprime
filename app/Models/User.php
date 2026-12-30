<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use App\Observers\UserObserver;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[ObservedBy([UserObserver::class])]
class User extends Authenticatable implements FilamentUser
{
    use HasFactory;
    use Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'client_type_id',
        'locker_code',
        'phone',
        'address_co',
        'city_co',
        'is_active',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active || $this->role === null) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->role->canAccessAdminPanel(),
            'portal' => $this->role->canAccessPortalPanel(),
            default => false,
        };
    }

    public function isDeveloper(): bool
    {
        return $this->role === UserRole::Developer;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin || $this->role === UserRole::Developer;
    }

    public function isBodega(): bool
    {
        return $this->role === UserRole::Bodega;
    }

    public function isCliente(): bool
    {
        return $this->role === UserRole::Cliente;
    }

    public function hasLocker(): bool
    {
        return filled($this->locker_code);
    }

    public function clientType(): BelongsTo
    {
        return $this->belongsTo(ClientType::class);
    }

    public function prealerts(): HasMany
    {
        return $this->hasMany(Prealert::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    public function receivedPackages(): HasMany
    {
        return $this->hasMany(Package::class, 'received_by');
    }

    public function consolidations(): HasMany
    {
        return $this->hasMany(Consolidation::class);
    }

    public function liquidations(): HasMany
    {
        return $this->hasMany(Liquidation::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function recordedShipmentEvents(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class, 'recorded_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeByRole(Builder $query, UserRole|string $role): Builder
    {
        $value = $role instanceof UserRole ? $role->value : $role;

        return $query->where('role', $value);
    }

    public function scopeClientes(Builder $query): Builder
    {
        return $query->where('role', UserRole::Cliente->value);
    }

    public function scopeStaff(Builder $query): Builder
    {
        return $query->whereIn('role', [
            UserRole::Admin->value,
            UserRole::Bodega->value,
        ]);
    }

    public function scopeStaffIncludingDeveloper(Builder $query): Builder
    {
        return $query->whereIn('role', [
            UserRole::Developer->value,
            UserRole::Admin->value,
            UserRole::Bodega->value,
        ]);
    }

    public function scopeByLockerCode(Builder $query, string $lockerCode): Builder
    {
        return $query->where('locker_code', strtoupper(trim($lockerCode)));
    }

    public function scopeByClientType(Builder $query, int $clientTypeId): Builder
    {
        return $query->where('client_type_id', $clientTypeId);
    }
}
