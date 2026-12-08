<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case KepalaLogistik = 'kepala_logistik';
    case PetugasGudang = 'petugas_gudang';
    case PetugasPengadaan = 'petugas_pengadaan';
    case KepalaUnit = 'kepala_unit';
    case PetugasUnit = 'petugas_unit';
    case Manajemen = 'manajemen';
    case Auditor = 'auditor';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin SIMRS',
            self::KepalaLogistik => 'Kepala Logistik',
            self::PetugasGudang => 'Petugas Logistik / Gudang',
            self::PetugasPengadaan => 'Petugas Pengadaan',
            self::KepalaUnit => 'Kepala Unit',
            self::PetugasUnit => 'Petugas Unit',
            self::Manajemen => 'Manajemen RS',
            self::Auditor => 'Auditor / Verifikator',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Admin => 'slate',
            self::KepalaLogistik => 'indigo',
            self::PetugasGudang => 'sky',
            self::PetugasPengadaan => 'amber',
            self::KepalaUnit => 'emerald',
            self::PetugasUnit => 'teal',
            self::Manajemen => 'purple',
            self::Auditor => 'rose',
        };
    }

    public function canViewPrices(): bool
    {
        return in_array($this, [
            self::Admin,
            self::KepalaLogistik,
            self::PetugasPengadaan,
            self::Manajemen,
            self::Auditor,
        ], true);
    }

    public function canManageMasters(): bool
    {
        return in_array($this, [
            self::Admin,
            self::KepalaLogistik,
        ], true);
    }

    public function canApproveRequisition(): bool
    {
        return in_array($this, [
            self::Admin,
            self::KepalaLogistik,
            self::KepalaUnit,
        ], true);
    }

    public function canApproveProcurement(): bool
    {
        return in_array($this, [
            self::Admin,
            self::KepalaLogistik,
        ], true);
    }

    public function canManageProcurement(): bool
    {
        return in_array($this, [
            self::Admin,
            self::KepalaLogistik,
            self::PetugasPengadaan,
        ], true);
    }

    public function canManageWarehouse(): bool
    {
        return in_array($this, [
            self::Admin,
            self::KepalaLogistik,
            self::PetugasGudang,
        ], true);
    }

    public function canApproveAdjustment(): bool
    {
        return in_array($this, [
            self::Admin,
            self::KepalaLogistik,
        ], true);
    }

    public function canOperateUnit(): bool
    {
        return in_array($this, [
            self::Admin,
            self::KepalaLogistik,
            self::KepalaUnit,
            self::PetugasUnit,
        ], true);
    }

    public function isReadOnly(): bool
    {
        return in_array($this, [
            self::Manajemen,
            self::Auditor,
        ], true);
    }
}
