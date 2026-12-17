# Daftar Peran, Pembagian Hak Akses (RBAC), dan Pembagian Menu — SIMRS Modul Logistik

Dokumen ini merangkum **8 peran pengguna (Role-Based Access Control)**, **pembagian kewenangan operasional & finansial**, serta **pembagian tampilan menu navigasi** pada aplikasi **SIMRS Modul Logistik**.

---

## 1. Daftar Peran Pengguna & Akun Demo

Seluruh akun demo menggunakan kata sandi default: **`password`** (dapat diakses juga melalui dropdown **Peran** / *Quick Role Switcher* di kanan atas halaman).

| No | Kode Role (`UserRole`) | Nama Peran | Cakupan Lokasi | Tanggung Jawab Utama | Akun Demo Terdaftar |
|---:|---|---|---|---|---|
| 1 | `admin` | **Admin SIMRS** | Lintas Gudang & Unit | Mengelola konfigurasi sistem, pengaturan role pengguna, seluruh master data, parameter ROP, dan pengawasan penuh sistem. | `admin@simrs.local` |
| 2 | `kepala_logistik` | **Kepala Logistik** | Gudang Utama & Lintas Unit | Memantau seluruh aktivitas logistik, menyetujui PR/permintaan/penyesuaian stok, melakukan pembalik transaksi (*reversal*), dan meninjau laporan/harga. | `kepala.logistik@simrs.local` |
| 3 | `petugas_gudang` | **Petugas Logistik / Gudang** | Gudang Tugas (`GDG-UTM`) & Lintas Distribusi Unit | Mencatat & memverifikasi penerimaan barang (GR), *picking* FEFO, pengiriman distribusi, pemeriksaan retur, mutasi gudang, stok opname, dan karantina batch *(tanpa akses harga)*. | `gudang@simrs.local` |
| 4 | `petugas_pengadaan` | **Petugas Pengadaan** | Lintas Gudang | Mengevaluasi perencanaan kebutuhan berbasis ROP, membuat PR & PO, memelihara master supplier & harga beli, serta memantau keterlambatan pengiriman supplier. | `pengadaan@simrs.local` |
| 5 | `kepala_unit` | **Kepala Unit** | Unit Tugas (`UNT-IGD`) | Meninjau, menyetujui, meminta revisi, atau menolak permintaan barang dari unit pelayanan yang dipimpinnya *(tanpa akses harga)*. | `kepala.igd@simrs.local` |
| 6 | `petugas_unit` | **Petugas Unit** | Unit Tugas masing-masing (`IGD`, `Ranap`, `ICU`, `Gizi`, `Farmasi`, `CSSD`) | Memantau stok unit sendiri, mengajukan permintaan & *auto-replenishment*, mengonfirmasi penerimaan barang dari gudang, mencatat pemakaian unit, dan mengajukan retur *(tanpa akses harga)*. | `perawat.igd@simrs.local`<br>`perawat.ranap@simrs.local`<br>`perawat.icu@simrs.local`<br>`petugas.gizi@simrs.local`<br>`petugas.farmasi@simrs.local`<br>`petugas.cssd@simrs.local` |
| 7 | `manajemen` | **Manajemen RS** | Lintas Gudang & Unit (*Read-Only*) | Memantau dashboard eksekutif, nilai aset persediaan, dana keluar, laporan keuangan, dan analitik KPI tanpa mengubah transaksi operasional. | `manajemen@simrs.local` |
| 8 | `auditor` | **Auditor / Verifikator** | Lintas Gudang & Unit (*Read-Only*) | Memeriksa jejak transaksi terkunci (*immutable ledger*), selisih opname, transaksi pembalik, anomali harga, dan *Audit Trail* tanpa mengubah data operasional. | `auditor@simrs.local` |

---

## 2. Matriks Pembagian Hak Akses Fungsional (RBAC)

Keterangan:
- **✅** = Diizinkan penuh
- **🔒 Lokasi** = Diizinkan sesuai gudang/unit tanggung jawabnya
- **👁️** = Hanya lihat (*Read-Only*)
- **❌** = Dibatasi / Ditolak sistem (`403 Forbidden` atau disembunyikan)

| Kewenangan / Fungsi Sistem | Admin SIMRS | Kepala Logistik | Petugas Gudang | Petugas Pengadaan | Kepala Unit | Petugas Unit | Manajemen RS | Auditor / SPI |
|---|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|
| **Melihat Harga Beli & Valuasi Rupiah (`canViewPrices`)** | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ | ✅ | ✅ |
| **Mengubah Role & Penugasan Akun User** | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Mengubah Pengaturan Sistem, SLA & Horizon Alert** | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | 👁️ | 👁️ |
| **Kelola Master Barang, Kategori, Satuan, Gudang, Unit & Parameter ROP** | ✅ | ✅ | 👁️ *(Barang & Gudang)* | 👁️ *(Barang & ROP)* | ❌ | ❌ | 👁️ | 👁️ |
| **Kelola Master Supplier & Update Harga Beli Barang** | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ | 👁️ | 👁️ |
| **Mengajukan Permintaan Barang & Auto-Replenishment Unit** | ✅ | ✅ | ❌ | ❌ | 🔒 Lokasi | 🔒 Lokasi | ❌ | ❌ |
| **Menyetujui / Revisi / Menolak Permintaan Unit (`ACC Permintaan`)** | ✅ | ✅ | ❌ | ❌ | 🔒 Lokasi | ❌ | ❌ | ❌ |
| **Mencatat Pemakaian / Konsumsi Barang di Unit** | ✅ | ✅ | ❌ | ❌ | 🔒 Lokasi | 🔒 Lokasi | ❌ | ❌ |
| **Konfirmasi Penerimaan Distribusi Barang di Unit** | ✅ | ✅ | ❌ | ❌ | 🔒 Lokasi | 🔒 Lokasi | ❌ | ❌ |
| **Membuat PR (Manual / Rekomendasi ROP) & Menerbitkan PO** | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ | 👁️ | 👁️ |
| **Menyetujui / Menolak Purchase Requisition (`ACC PR`)** | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Penerimaan & Verifikasi Barang Masuk Supplier (Goods Receipt)** | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | 👁️ | 👁️ |
| **Picking Batch FEFO & Pengiriman Distribusi ke Unit** | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | 👁️ | 👁️ |
| **Mengajukan Retur Barang** | ✅ | ✅ | ✅ | ❌ | ✅ | ✅ | ❌ | ❌ |
| **Pemeriksaan Fisik & Keputusan Disposisi Retur (`Restock` / `Karantina`)** | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | 👁️ | 👁️ |
| **Mutasi Stok Antar-Gudang & Karantina Batch Expired** | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | 👁️ | 👁️ |
| **Input Hitung Fisik Stok Opname** | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | 👁️ | 👁️ |
| **ACC Penyesuaian Stok (`Stock Adjustment`) & Transaksi Pembalik (`Reversal`)** | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Menindaklanjuti Status Alert (`Acknowledge` / `In Progress` / `Resolve`)** | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | 👁️ | 👁️ |
| **Ekspor Laporan Operasional (CSV / Excel & Cetak PDF)** | ✅ | ✅ | ✅ *(Tanpa Harga)* | ✅ | ❌ | ❌ | ✅ | ✅ |
| **Akses Laporan Keuangan, Analitik KPI, Anti-Fraud & Audit Trail** | ✅ | ✅ | ❌ | ✅ *(Lap. Keuangan)* | ❌ | ❌ | ✅ | ✅ |

---

## 3. Matriks Pembagian Menu Navigasi per Peran

Tabel berikut memetakan seluruh menu pada sidebar aplikasi beserta rute URL dan hak akses tampilannya untuk masing-masing peran:

- **🟢 Kelola** = Menu tampil & dapat membuat/memproses transaksi
- **🔵 Lihat** = Menu tampil dalam mode pemantauan / *read-only*
- **⚪ —** = Menu disembunyikan dari sidebar & diproteksi middleware role (`403`)

| Grup Sidebar | Nama Menu | Path / URL | Admin SIMRS | Kepala Logistik | Petugas Gudang | Petugas Pengadaan | Kepala Unit | Petugas Unit | Manajemen RS | Auditor / SPI |
|---|---|---|---|---|---|---|---|---|---|---|
| **Utama** | Dashboard ( + Workspace Tugas & Chat Tim) | `/` | 🟢 Kelola | 🟢 Kelola | 🟢 Kelola | 🟢 Kelola | 🟢 Kelola | 🟢 Kelola | 🔵 Lihat | 🔵 Lihat |
| **Utama** | Alerts & ROP | `/monitoring/alerts` | 🟢 Kelola | 🟢 Kelola | 🟢 Kelola | 🟢 Kelola | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Operasional** | Permintaan Unit | `/requisitions` | 🟢 Kelola + ACC | 🟢 Kelola + ACC | 🔵 Lihat Antrean | ⚪ — | 🟢 Kelola + ACC | 🟢 Ajukan | 🔵 Lihat | 🔵 Lihat |
| **Operasional** | Distribusi FEFO / Penerimaan Unit | `/distributions` | 🟢 Picking & Terima | 🟢 Picking & Terima | 🟢 Picking & Kirim | ⚪ — | 🟢 Konfirmasi Terima | 🟢 Konfirmasi Terima | 🔵 Lihat | 🔵 Lihat |
| **Operasional** | Retur Barang | `/returns` | 🟢 Ajukan & Periksa | 🟢 Ajukan & Periksa | 🟢 Ajukan & Periksa | ⚪ — | 🟢 Ajukan Retur | 🟢 Ajukan Retur | 🔵 Lihat | 🔵 Lihat |
| **Operasional** | Stok Divisi / Unit (`Stok Unit Saya`) | `/unit-stocks` | 🟢 Semua Unit | 🟢 Semua Unit | ⚪ — | ⚪ — | 🟢 Replenish Unit | 🟢 Replenish Unit | 🔵 Semua Unit | 🔵 Semua Unit |
| **Operasional** | Pemakaian Unit | `/unit-stocks/consumptions` | 🟢 Catat & Lihat | 🟢 Catat & Lihat | ⚪ — | ⚪ — | 🟢 Catat Pemakaian | 🟢 Catat Pemakaian | 🔵 Lihat | 🔵 Lihat |
| **Pengadaan** | Perencanaan ROP | `/procurement/planning` | 🟢 Generate PR | 🟢 Generate PR | ⚪ — | 🟢 Generate PR | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Pengadaan** | Purchase Requisition | `/procurement/prs` | 🟢 Buat + ACC PR | 🟢 Buat + ACC PR | ⚪ — | 🟢 Buat PR | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Pengadaan** | Purchase Order | `/procurement/pos` | 🟢 Buat & Follow-up | 🟢 Buat & Follow-up | ⚪ — | 🟢 Buat & Follow-up | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Gudang** | Penerimaan (GR) | `/receipts` | 🟢 Catat & Verifikasi | 🟢 Catat & Verifikasi | 🟢 Catat & Verifikasi | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Gudang** | Stok Gudang | `/warehouse/stocks` | 🔵 Lihat Semua | 🔵 Lihat Semua | 🔵 Lihat Semua | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat Semua | 🔵 Lihat Semua |
| **Gudang** | Kartu Stok | `/warehouse/stock-cards` | 🟢 + Reversal | 🟢 + Reversal | 🔵 Lihat Mutasi | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat Mutasi | 🔵 Lihat Mutasi |
| **Gudang** | Mutasi Gudang | `/warehouse/transfers` | 🟢 Kirim & Terima | 🟢 Kirim & Terima | 🟢 Kirim & Terima | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Gudang** | Stok Opname | `/warehouse/opnames` | 🟢 Opname + ACC Adj | 🟢 Opname + ACC Adj | 🟢 Input Opname | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Gudang** | Batch & Expiry | `/monitoring/batches` | 🟢 Karantina Batch | 🟢 Karantina Batch | 🟢 Karantina Batch | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Master Data** | Master Barang | `/master/items` | 🟢 Tambah & Status | 🟢 Tambah & Status | 🔵 Lihat *(Tanpa Harga)* | 🔵 Lihat *(+ Harga)* | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Master Data** | Master Harga Beli | `/master/prices` | 🟢 Update Harga | 🟢 Update Harga | ⚪ — | 🟢 Update Harga | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Master Data** | Supplier | `/master/suppliers` | 🟢 Tambah Supplier | 🟢 Tambah Supplier | ⚪ — | 🟢 Tambah Supplier | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Master Data** | Parameter ROP | `/master/parameters` | 🟢 Ubah Parameter | 🟢 Ubah Parameter | ⚪ — | 🔵 Lihat Parameter | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Master Data** | Gudang & Rak | `/master/warehouses` | 🟢 Tambah Gudang/Rak | 🟢 Tambah Gudang/Rak | 🔵 Lihat Lokasi Rak | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Master Data** | Divisi / Unit RS | `/master/hospital-units` | 🟢 Tambah Unit | 🟢 Tambah Unit | ⚪ — | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Master Data** | Kategori & Satuan | `/master/categories-units` | 🟢 Tambah Kat/Satuan | 🟢 Tambah Kat/Satuan | ⚪ — | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat | 🔵 Lihat |
| **Laporan & Kontrol** | Laporan Stok (9 Jenis Laporan + CSV/PDF) | `/reports` | 🟢 Lihat & Ekspor | 🟢 Lihat & Ekspor | 🟢 Ekspor *(Tanpa Harga)* | 🟢 Lihat & Ekspor | ⚪ — | ⚪ — | 🟢 Lihat & Ekspor | 🟢 Lihat & Ekspor |
| **Laporan & Kontrol** | Laporan Keuangan | `/reports/financial` | 🟢 Lihat & Ekspor | 🟢 Lihat & Ekspor | ⚪ — | 🟢 Lihat & Ekspor | ⚪ — | ⚪ — | 🟢 Lihat & Ekspor | 🟢 Lihat & Ekspor |
| **Laporan & Kontrol** | Analitik KPI | `/analytics` | 🔵 Lihat Analitik | 🔵 Lihat Analitik | ⚪ — | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat Analitik | 🔵 Lihat Analitik |
| **Laporan & Kontrol** | Anti-Fraud & Selisih | `/monitoring/fraud` | 🔵 Pantau Ledger | 🔵 Pantau Ledger | ⚪ — | ⚪ — | ⚪ — | ⚪ — | 🔵 Pantau Ledger | 🔵 Pantau Ledger |
| **Laporan & Kontrol** | Sinkronisasi SIMRS & API JSON | `/integrations/simrs` | 🔵 Uji & Pantau API | 🔵 Uji & Pantau API | ⚪ — | ⚪ — | ⚪ — | ⚪ — | 🔵 Uji & Pantau API | 🔵 Uji & Pantau API |
| **Laporan & Kontrol** | Audit Trail | `/settings/audit-logs` | 🔵 Semua Log | 🔵 Semua Log | ⚪ — | ⚪ — | ⚪ — | ⚪ — | 🔵 Semua Log | 🔵 Semua Log |
| **Laporan & Kontrol** | Pengaturan Role & Sistem | `/settings` | 🟢 Sistem + Ubah Role | 🟢 Pengaturan Sistem | ⚪ — | ⚪ — | ⚪ — | ⚪ — | 🔵 Lihat Matriks | 🔵 Lihat Matriks |
| **Widget Global** | Floating Asisten AI Logistik | Pop-up Kanan Bawah | 🟢 Panduan & Otomasi | 🟢 Panduan & Otomasi | 🟢 Panduan & Otomasi | 🟢 Panduan & Otomasi | 🟢 Panduan & Otomasi | 🟢 Panduan & Otomasi | 🔵 Panduan & Cek Stok | 🔵 Panduan & Cek Stok |

---

## 4. Ringkasan Fokus Menu per Kelompok Peran

1. **Kelompok Supervisi & Kontrol Penuh (`Admin SIMRS` & `Kepala Logistik`)**
   - Melihat **seluruh 30 menu** di sidebar beserta informasi harga pembelian dan valuasi rupiah.
   - Memiliki wewenang persetujuan tertinggi: **ACC PR Pengadaan**, **ACC Penyesuaian Stok Opname (`Stock Adjustment`)**, **Transaksi Pembalik (`Reversal`)**, dan pengaturan parameter ROP/SLA.
   - Khusus **Admin SIMRS** memiliki hak eksklusif mengubah *Role* dan penugasan lokasi pengguna pada menu **Pengaturan Role** (`/settings`).

2. **Kelompok Operasional Gudang (`Petugas Logistik / Gudang`)**
   - Fokus pada fisik barang: **Dashboard**, **Alerts & ROP**, **Permintaan Unit**, **Distribusi FEFO**, **Retur Barang**, **Penerimaan (GR)**, **Stok Gudang**, **Kartu Stok**, **Mutasi Gudang**, **Stok Opname**, **Batch & Expiry**, **Master Barang**, **Gudang & Rak**, dan **Laporan Stok**.
   - Seluruh kolom **Harga Standar, Estimasi Biaya, dan Nilai Aset (Rp)** otomatis disembunyikan.

3. **Kelompok Pembelian & Pemasok (`Petugas Pengadaan`)**
   - Fokus pada rantai pasok eksternal & harga: **Dashboard**, **Alerts & ROP**, **Perencanaan ROP**, **Purchase Requisition**, **Purchase Order**, **Master Barang**, **Master Harga Beli**, **Supplier**, **Parameter ROP**, **Laporan Stok**, dan **Laporan Keuangan**.
   - Dapat membuat PR, menerbitkan PO, dan memperbarui harga beli supplier (kenaikan ≥ 15% otomatis memicu *Price Anomaly Alert*), namun tetap membutuhkan **ACC Kepala Logistik / Admin** untuk persetujuan PR.

4. **Kelompok Pelayanan Klinis & Penunjang (`Kepala Unit` & `Petugas Unit`)**
   - Fokus pada kebutuhan pelayanan pasien tanpa terbebani menu gudang/pengadaan: **Dashboard**, **Permintaan Unit**, **Penerimaan Unit** (`/distributions`), **Retur Barang**, **Stok Unit Saya** (`/unit-stocks`), dan **Pemakaian Unit** (`/unit-stocks/consumptions`).
   - Dibatasi secara lokasi (`canAccessUnit`) hanya pada unit tugasnya masing-masing (mis. IGD, Rawat Inap, ICU, Gizi, Farmasi, CSSD), serta tanpa akses harga beli.
   - **Kepala Unit** memiliki tombol **Setujui / Revisi / Tolak** pada permintaan barang unit, sedangkan **Petugas Unit** hanya dapat mengajukan permintaan.

5. **Kelompok Eksekutif & Pengawasan Independen (`Manajemen RS` & `Auditor / Verifikator`)**
   - Melihat seluruh menu laporan, keuangan, KPI, *Anti-Fraud Monitor*, *Sinkronisasi SIMRS*, dan *Audit Trail* beserta rincian harga/valuasi aset secara lengkap dalam mode **Read-Only** (seluruh form perubahan transaksi operasional dinonaktifkan dan diproteksi middleware).
