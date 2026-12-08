# SIMRS Modul Logistik — Smart Inventory Management, Warehouse & Unit Replenishment

Implementasi lengkap **Modul Logistik Sistem Informasi Manajemen Rumah Sakit (SIMRS)** berbasis **Laravel 13 + Tailwind CSS v4** mencakup **Tahap 1 (MVP Operasional)**, **Tahap 2 (Smart Inventory, Unit Replenishment & FEFO)**, dan **Tahap 3 (Analitik KPI, Slow-Moving & Evaluasi Supplier)**.

---

## 1. Cara Menjalankan Aplikasi (How to Run)

### Opsi A — Langsung Jalan (Quick Start dengan SQLite & XAMPP PHP)

Database SQLite (`database/database.sqlite`) sudah dimigrasikan, diisi data simulasi rumah sakit, dan aset frontend Vite/Tailwind sudah di-*build*.

Jalankan perintah berikut di terminal pada folder proyek:

```powershell
composer run serve-xampp
```

> **Catatan:** Skrip `serve-xampp` otomatis memuat ekstensi PHP (`mbstring`, `pdo_sqlite`, `sqlite3`, `pdo_mysql`, `curl`, `intl`, `gd`) dari `C:\xampp\php\ext` tanpa perlu mengubah `php.ini` secara manual.

Buka browser ke:
- **URL:** `http://127.0.0.1:8000`

---

### Opsi B — Setup Standar / Menggunakan MySQL XAMPP

Jika Anda mengaktifkan ekstensi secara global di `C:\xampp\php\php.ini`, pastikan baris berikut tidak dikomentari (hapus tanda `;` di depannya):

```ini
extension=curl
extension=gd
extension=intl
extension=mbstring
extension=mysqli
extension=pdo_mysql
extension=pdo_sqlite
extension=sqlite3
```

Jika ingin menggunakan **MySQL XAMPP** sebagai pengganti SQLite:
1. Nyalakan **MySQL** di XAMPP Control Panel dan buat database `simrs_logi`.
2. Ubah konfigurasi database pada file `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=simrs_logi
   DB_USERNAME=root
   DB_PASSWORD=
   ```
3. Jalankan migrasi, seeder, build frontend, dan server:
   ```powershell
   php artisan migrate:fresh --seed
   npm.cmd run build
   php artisan serve
   ```

---

### Reset Ulang Data Simulasi Kapan Saja

Untuk mengembalikan seluruh saldo stok, batch, dan alert ke kondisi awal simulasi:

```powershell
php -d extension_dir=C:\xampp\php\ext -d extension=mbstring -d extension=pdo_sqlite -d extension=sqlite3 -d extension=pdo_mysql artisan migrate:fresh --seed
```
*(Atau cukup `php artisan migrate:fresh --seed` jika ekstensi sudah diaktifkan di `php.ini`).*

---

## 2. Akun Demo & Quick Role Switcher (8 Peran RBAC)

Seluruh akun demo menggunakan kata sandi: **`password`**.

Anda dapat:
1. Klik langsung salah satu kartu **Quick Role Demo** pada halaman `/login`, **atau**
2. Mengganti peran secara instan kapan saja lewat dropdown **`Demo Peran`** di bagian kanan atas halaman.

| Peran | Email | Lokasi / Cakupan | Hak Akses Utama |
|---|---|---|---|
| **Admin SIMRS** | `admin@simrs.local` | Lintas Lokasi | Konfigurasi sistem, manajemen role/user, seluruh master data |
| **Kepala Logistik** | `kepala.logistik@simrs.local` | Gudang Utama & Lintas Unit | Approval PR/permintaan/penyesuaian stok, pembalik transaksi, laporan & harga |
| **Petugas Gudang** | `gudang@simrs.local` | Gudang Utama (`GDG-UTM`) | Penerimaan (GR), picking FEFO, distribusi, mutasi, stok opname, karantina *(tanpa akses harga)* |
| **Petugas Pengadaan** | `pengadaan@simrs.local` | Lintas Gudang | Perencanaan kebutuhan ROP, buat PR & PO, tindak lanjut supplier, akses harga |
| **Kepala Unit** | `kepala.igd@simrs.local` | IGD (`UNT-IGD`) | Meninjau & menyetujui permintaan barang unit *(tanpa akses harga)* |
| **Petugas Unit** | `perawat.igd@simrs.local` | IGD (`UNT-IGD`) | Cek stok unit, ajukan permintaan/replenishment, konfirmasi terima barang, catat konsumsi |
| **Manajemen RS** | `manajemen@simrs.local` | Lintas Lokasi | *Read-only* dashboard, nilai persediaan, laporan & analitik KPI |
| **Auditor / SPI** | `auditor@simrs.local` | Lintas Lokasi | *Read-only* dokumen transaksi, kartu stok, nilai & Audit Trail |

---

## 3. Panduan Pemeriksaan Fitur & Skenario (How to Check)

### A. Menjalankan Automated Test Suite (`LG-001` s/d `LG-018`)

Proyek dilengkapi pengujian otomatis PHPUnit (`tests/Feature/LogisticsSystemTest.php`) yang memverifikasi 18 kriteria penerimaan dokumen rancangan (`LG-001` s/d `LG-018`) serta *smoke test* seluruh 26 halaman & ekspor CSV:

```powershell
php -d extension_dir=C:\xampp\php\ext -d extension=mbstring -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit
```
*(Atau `php artisan test` bila ekstensi sudah aktif di `php.ini`).*

---

### B. Checklist Pemeriksaan Manual di Browser

1. **Skenario A — Stok Gudang Mencapai Reorder Point (ROP)**
   - Buka **Dashboard Logistik** (`/`) atau **Monitoring → Decision Alerts & ROP** (`/monitoring/alerts`).
   - Periksa alert **`Reorder Alert — Sarung Tangan Medis Nitrile`** di Gudang Utama:
     - Stok tersedia: `30 Box`, pemakaian `5 Box/hari`, lead time `4 hari`, safety stock `10 Box` → **ROP = `30 Box`**, estimasi persediaan **`6 hari`**, usulan pengadaan **`100 Box`** (target `130 Box`).
   - Klik **`Buat PR →`** (atau buka `/procurement/planning`), centang item yang direkomendasikan, lalu klik **`⚡ Buat PR dari Item Terpilih`**.

2. **Skenario B — Stok Unit Hampir Habis Padahal Gudang Utama Masih Tersedia**
   - Buka **Gudang & Stok Unit → Stok Unit & Replenishment** (`/unit-stocks`).
   - Pilih **Instalasi Gawat Darurat (IGD)**: terlihat **Masker Bedah Medis 3-Ply** di IGD tersisa **`5 Box`** (di bawah batas minimum `10 Box`), sementara **Gudang Utama** memiliki **`100 Box`**.
   - Klik **`⚡ Buat Permintaan Replenishment Otomatis`** → permintaan otomatis masuk ke `/requisitions`.

3. **Skenario C — Expiry Monitoring 5 Tingkat, Prioritas Picking FEFO & Blokir Batch Expired**
   - Buka **Monitoring → Batch, Lot & Expiry FEFO** (`/monitoring/batches`):
     - Lihat **Kasa Steril Batch `B001`** (`20 Box`, sisa ~7 hari — status *Segera Expired*) berada di urutan atas sebelum Batch `B002` (sisa ~9 bulan).
     - Lihat **Cairan Antiseptik Batch `HRB-EXP-2026`** yang sudah melewati tanggal kedaluwarsa otomatis berstatus **`EXPIRED — DIBLOKIR`** dan tidak dihitung dalam stok tersedia.
   - Uji alur distribusi FEFO:
     1. Buka `/requisitions`, setujui permintaan Rawat Inap (`REQ-202612-0002` untuk Kasa Steril) menggunakan peran **Kepala Unit / Kepala Logistik**.
     2. Buka **Picking FEFO & Distribusi** (`/distributions`) menggunakan peran **Petugas Gudang**: sistem otomatis menyarankan **Batch `B001`** (FEFO). Klik **`Picking & Kirim Unit`** → stok gudang berkurang dan status menjadi **`IN_TRANSIT`**.
     3. Beralih ke peran **Petugas Unit / Kepala Logistik**, lalu klik **`✓ Konfirmasi Penerimaan Unit`** pada `/distributions` → stok berpindah dari *In-Transit* menjadi stok fisik unit.

4. **Skenario D — Stok Kritis, Rekomendasi Redistribusi Antar-Gudang & Delayed PO**
   - Buka **Perencanaan Kebutuhan** (`/procurement/planning`): **Apron Medis** di Gudang Utama berstatus kritis (`4 Pack` < safety stock `10 Pack`), dan kolom **Opsi Redistribusi** menampilkan informasi surplus `30 Pack` di **Gudang Satelit Bedah & Darurat**.
   - Buka **Mutasi Antar-Gudang** (`/warehouse/transfers`) untuk mengirim mutasi dari Gudang Satelit ke Gudang Utama dan mengonfirmasi penerimaannya.
   - Buka **Purchase Order (PO)** (`/procurement/pos`): lihat `PO-202612-0001` yang melewati estimasi tiba ditandai **`TERLAMBAT (LEWAT ETA)`** dan memicu *Delayed PO Alert*.

5. **Stok Opname, Persetujuan Adjustment & Koreksi Transaksi Pembalik**
   - Buka **Stok Opname & Adjustment** (`/warehouse/opnames`): masukkan hasil hitung fisik yang berbeda dari stok sistem → sistem mencatat selisih (`waiting_verification`) dan membuat dokumen *Stock Adjustment* yang baru mengubah saldo setelah disetujui **Kepala Logistik / Admin**.
   - Buka **Kartu Stok & Koreksi** (`/warehouse/stock-cards`) sebagai **Kepala Logistik**: uji tombol **`Balik`** dengan alasan koreksi → sistem membuat transaksi `reversal` tanpa menghapus riwayat transaksi asal.

6. **Pembatasan Hak Akses (RBAC) & Visibilitas Harga**
   - Ganti peran di kanan atas ke **`Petugas Gudang`** atau **`Petugas Unit`**: perhatikan nilai rupiah persediaan & harga satuan otomatis disembunyikan, serta tombol persetujuan / tambah master barang tidak tersedia (dan endpoint menolak dengan `403 Forbidden`).
   - Buka **Laporan Operasional & Ekspor** (`/reports`) untuk mengunduh **CSV/Excel** atau **Cetak PDF**, **Analitik KPI** (`/analytics`) untuk evaluasi performa supplier & *slow-moving items*, serta **Audit Trail** (`/settings/audit-logs`) untuk memeriksa seluruh jejak aktivitas pengguna.
