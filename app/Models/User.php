<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'warehouse_id',
    'hospital_unit_id',
    'can_access_all_locations',
    'is_active',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'can_access_all_locations' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function hospitalUnit(): BelongsTo
    {
        return $this->belongsTo(HospitalUnit::class);
    }

    public function roleEnum(): UserRole
    {
        if ($this->role instanceof UserRole) {
            return $this->role;
        }

        return UserRole::tryFrom((string) $this->role) ?? UserRole::PetugasGudang;
    }

    public function hasAnyRole(array $roles): bool
    {
        $current = $this->roleEnum()->value;
        foreach ($roles as $role) {
            $value = $role instanceof UserRole ? $role->value : (string) $role;
            if ($current === $value) {
                return true;
            }
        }

        return false;
    }

    public function canAccessWarehouse(int $warehouseId): bool
    {
        if ($this->can_access_all_locations || $this->hasAnyRole([UserRole::Admin, UserRole::KepalaLogistik, UserRole::PetugasPengadaan, UserRole::Manajemen, UserRole::Auditor])) {
            return true;
        }

        if ($this->warehouse_id === null) {
            return true;
        }

        return (int) $this->warehouse_id === $warehouseId;
    }

    public function canAccessUnit(int $unitId): bool
    {
        if ($this->can_access_all_locations || $this->hasAnyRole([UserRole::Admin, UserRole::KepalaLogistik, UserRole::PetugasGudang, UserRole::Manajemen, UserRole::Auditor])) {
            return true;
        }

        if ($this->hospital_unit_id === null) {
            return true;
        }

        return (int) $this->hospital_unit_id === $unitId;
    }
}
