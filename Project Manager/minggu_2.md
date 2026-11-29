# Dokumentasi Minggu 3 — Implementasi Awal Backend dan FrontEnd PKLin

**Proyek:** PKLin — Aplikasi Presensi PKL
**Mata Kuliah:** Software Development, Teknik Informatika, Universitas Nusantara PGRI Kediri
**Kelompok:** Kelompok 1
**Repository:** `pklin-dbd-team`
**Framework:** Laravel 13 (PHP ^8.3)

---

## 1. Tujuan

Minggu ini hasil perancangan pada minggu sebelumnya (arsitektur sistem, ERD, dan desain UI) mulai diimplementasikan menjadi kode. Pekerjaan dibagi dua sesuai peran anggota tim:

1. **Backend:** menerjemahkan ERD menjadi migrasi database, model Eloquent beserta relasinya, dan data awal (seeder).
2. **FrontEnd:** membangun halaman login dan dashboard administrator berdasarkan desain UI.

## 2. Ringkasan Progres

| Bagian | Yang sudah ada | Status |
|---|---|---|
| Backend | 13 migrasi tabel sesuai ERD, 13 model dengan relasi, seeder data awal | Selesai tahap awal |
| FrontEnd | Login, logout, pembatasan akses per peran, dashboard administrator (statistik, tab, pencarian, filter, paginasi) | Selesai untuk peran admin |
| REST API dan JWT | Belum | Belum dikerjakan |
| Presensi (foto, GPS, validasi jarak) | Belum | Belum dikerjakan |
| Dashboard DUDI dan Pembimbing, aplikasi mobile Flutter | Belum | Belum dikerjakan |

## 3. Struktur Repository

```
pklin-dbd-team/
├── Backend/      # Laravel: database (migrasi, model, seeder)
└── FrontEnd/     # Laravel: login dan dashboard admin (Blade, CSS, JS)
```

Kedua folder adalah proyek Laravel yang berdiri sendiri, masing-masing dengan `composer.json`, `.env.example`, dan databasenya sendiri.

---

## 4. Backend

### 4.1 Migrasi Database

Seluruh tabel pada ERD sudah dibuat sebagai migrasi:

| Tabel | Keterangan | Aturan penting |
|---|---|---|
| `users` | Akun login: name, username, email, password, role, status | `username` unik, `status` default `aktif` |
| `siswa` | Profil siswa: nis, nama, no_telp, email, kelas, alamat | `id_user` unik, `nis` unik, soft delete |
| `guru` | Profil guru pembimbing: nip, nama, email, no_telp | `id_user` unik, `nip` unik, soft delete |
| `mitra` | Data DUDI: nama_instansi, nama_pembimbing, alamat, latitude, longitude, no_telp | `id_user` unik, soft delete |
| `periode` | Periode PKL: tahun_ajaran, semester, tanggal_mulai, tanggal_selesai, status | `tahun_ajaran` unik |
| `penempatan` | Menghubungkan siswa, guru, mitra, dan periode | Unik pada pasangan `id_siswa` dan `id_periode` |
| `aturan` | Jam masuk, jam pulang, dan radius GPS tiap mitra | `radius_gps` default 50 |
| `hari_libur` | Tanggal libur tiap mitra | Indeks pada `tanggal` |
| `presensi` | Waktu, koordinat, jarak (meter), foto masuk dan pulang, status kehadiran | Unik pada `id_penempatan` dan `tanggal`, `status_kehadiran` default `alpha` |
| `kegiatan` | Jurnal kegiatan harian | Indeks pada `id_penempatan` dan `tanggal` |
| `aspek_penilaian` | Aspek dan bobot penilaian | Bobot bertipe desimal |
| `penilaian` | Nilai akhir, predikat, catatan, status | `id_penempatan` unik, `status` default `draft` |
| `detail_penilaian` | Nilai dan catatan per aspek | Unik pada pasangan `id_penilaian` dan `id_aspek_penilaian` |

Aturan unik pada `presensi` mencegah presensi ganda dalam satu hari (KNF-06), dan koordinat serta jarak disimpan bersama tiap presensi (KNF-05).

### 4.2 Model dan Relasi

| Model | Relasi |
|---|---|
| `User` | hasOne `Siswa`, `Guru`, `Mitra`. Password otomatis di-hash. |
| `Siswa`, `Guru`, `Mitra` | belongsTo `User`, hasMany `Penempatan` (Mitra juga hasMany `Aturan` dan `HariLibur`) |
| `Penempatan` | belongsTo `Siswa`, `Guru`, `Mitra`, `Periode`. hasMany `Presensi` dan `Kegiatan`. hasOne `Penilaian`. |
| `Presensi`, `Kegiatan` | belongsTo `Penempatan` |
| `Penilaian` | hasMany `DetailPenilaian` |
| `DetailPenilaian` | belongsTo `Penilaian` dan `AspekPenilaian` |
| `Aturan`, `HariLibur` | belongsTo `Mitra` |
| `Periode` | hasMany `Penempatan` |

Kolom koordinat dan jarak sudah di-cast ke `float`, dan kolom tanggal ke `date`.

### 4.3 Seeder

`DatabaseSeeder` membuat satu akun untuk tiap peran beserta data pendukungnya:

| Username | Peran | Data pendukung |
|---|---|---|
| `admin` | admin | - |
| `guru1` | guru | Profil guru |
| `mitra1` | mitra | PT Mitra Sejati, Kediri, lengkap dengan koordinat |
| `siswa1` | siswa | Kelas XII TKJ |

Seeder juga membuat periode 2026/2027 dan satu penempatan yang menghubungkan siswa, guru, dan mitra tersebut. Kata sandi contoh ada pada berkas seeder dan harus diganti sebelum aplikasi dipakai sungguhan.

---

## 5. FrontEnd

### 5.1 Fitur

| Fitur | Penjelasan |
|---|---|
| Login | Form username dan kata sandi dengan validasi, pesan galat berbahasa Indonesia, opsi "Ingat saya", tombol tampil/sembunyikan kata sandi, dan pembatasan 10 percobaan per menit |
| Logout | Menghapus sesi dan token CSRF |
| Pembatasan akses | `RoleMiddleware` menolak akses (403) bila peran tidak sesuai. Saat ini baru `admin` yang diizinkan login, akun peran lain mendapat pesan bahwa dashboard-nya belum tersedia. |
| Dashboard admin | Sapaan, jam WIB berjalan, tombol muat ulang, dan kartu statistik: total siswa, pembimbing aktif, mitra DUDI, serta presensi hari ini (hadir, izin, alpha) |
| Tab data | Data Siswa, Data Pembimbing, dan Mitra DUDI, masing-masing dengan jumlah data |
| Pencarian dan filter | Pencarian lintas kolom dan filter jurusan pada tab siswa |
| Paginasi | Pilihan 5, 10, 25, atau 50 baris per halaman |
| Menu lain | Kelola Data, Penempatan PKL, Monitoring Presensi, Laporan & Rekap, Koordinasi Mitra, Penilaian, dan Pengaturan masih placeholder dan menampilkan notifikasi "fitur belum tersedia" |

### 5.2 Rute

| Metode | URL | Keterangan |
|---|---|---|
| GET | `/` | Mengarahkan ke dashboard bila sudah login, ke login bila belum |
| GET | `/login` | Halaman login |
| POST | `/login` | Proses login (maksimal 10 kali per menit) |
| POST | `/logout` | Proses logout |
| GET | `/admin/dashboard` | Dashboard admin (wajib login dan peran `admin`) |

### 5.3 Struktur Berkas Utama

| Berkas | Fungsi |
|---|---|
| `routes/web.php` | Definisi rute |
| `app/Http/Controllers/Auth/LoginController.php` | Login dan logout |
| `app/Http/Controllers/Admin/DashboardController.php` | Statistik, tab, pencarian, filter, paginasi |
| `app/Http/Middleware/RoleMiddleware.php` | Pembatasan akses per peran |
| `resources/views/` | Layout, halaman login, dashboard, paginasi, dan komponen ikon |
| `public/css/pklin.css`, `public/js/pklin.js` | Gaya tampilan (responsif), jam berjalan, notifikasi, dan tampil/sembunyi kata sandi |
| `config/pklin.php` | Label tahun ajaran dan jam masuk |
| `database/seeders/PklinSeeder.php` | Data contoh |

### 5.4 Data Contoh

Seeder FrontEnd membuat 1 admin, 2 pembimbing, 4 mitra DUDI (3 di antaranya punya akun), dan 13 siswa dari jurusan TKJ, RPL, DKV, dan TKR, lengkap dengan penempatan. Presensi hari itu diisi 10 data dengan status campuran, sehingga dashboard menampilkan 8 hadir, 2 izin/sakit, dan 3 alpha.

---

## 6. Cara Menjalankan

**Backend**

```bash
cd Backend
composer install
cp .env.example .env
php artisan key:generate
# atur koneksi database di .env, lalu:
php artisan migrate --seed
```

**FrontEnd**

```bash
cd FrontEnd
composer install
cp .env.example .env
php artisan key:generate
```

Atur `.env` sesuai petunjuk pada `FrontEnd/README.md` (MySQL dengan database `pklin`, `APP_TIMEZONE=Asia/Jakarta`, dan `APP_LOCALE=id`), lalu:

```bash
php artisan migrate --seed
php artisan serve
```

Aplikasi dibuka di `http://127.0.0.1:8000`.

---

## 7. Capaian terhadap Kebutuhan Proposal

| Kode | Kebutuhan | Status |
|---|---|---|
| KF-01 | Login dan logout berdasarkan peran | Sebagian: baru peran admin |
| KF-10 | Rekap presensi | Sebagian: baru ringkasan presensi harian |
| KF-11 | Pengelolaan data pengguna | Sebagian: baru menampilkan data, belum tambah, ubah, dan nonaktifkan |
| KF-02 sampai KF-09, KF-12, KF-14 | Presensi, foto, GPS, validasi jarak, riwayat, jurnal, pemantauan, lokasi PKL, input nilai | Belum. Struktur databasenya sudah tersedia. |
| KNF-03 | Hak akses per peran | Sebagian: middleware sudah ada |
| KNF-01, KNF-02 | JWT dan HTTPS | Belum |

## 8. Catatan dan Temuan

Beberapa hal yang perlu diselaraskan pada tahap berikutnya:

1. **Skema database FrontEnd dan Backend belum sama.** FrontEnd memakai tabel sederhana (`siswa.nisn`, `dudi`, `pembimbing`, `users.aktif`, peran `dudi` dan `pembimbing`), sedangkan Backend mengikuti ERD (`siswa.nis`, `mitra`, `guru`, `users.status`, peran `mitra` dan `guru`). Keduanya perlu disatukan agar dashboard membaca database yang sama dengan Backend.
2. **Kolom presensi belum boleh kosong.** Pada migrasi `presensi`, kolom pulang (`waktu_pulang`, koordinat pulang, `jarak_pulang_meter`, `foto_pulang`), `foto_bukti`, dan `catatan` tidak bertanda nullable. Padahal presensi masuk tercatat lebih dulu, sehingga kolom-kolom ini perlu nullable seperti pada ERD. Hal serupa berlaku untuk `catatan` pada `penilaian`.
3. **Salah ketik pada migrasi `mitra`:** `nullabel()` seharusnya `nullable()`, sehingga `no_telp` belum opsional seperti yang dimaksud.
4. **Relasi model yang perlu dirapikan:** `Periode::aspekPenilaian()` merujuk kolom `id_periode` yang tidak ada pada tabel `aspek_penilaian`, dan `Penilaian::penilaian()` sebenarnya relasi ke `Penempatan`, sehingga lebih tepat dinamai `penempatan()`.
5. **Database default masih SQLite** pada `.env.example`, sedangkan proposal merencanakan PostgreSQL. Atur `DB_CONNECTION` sesuai database yang dipakai tim.
6. **Label tahun ajaran** pada `config/pklin.php` masih bernilai bawaan "TA 2024/2025 - Semester Ganjil". Ubah lewat variabel `PKLIN_TAHUN_AJARAN` di `.env`.
7. **README Backend masih bawaan Laravel** dan perlu diganti dengan penjelasan proyek.

## 9. Rencana Minggu Berikutnya

- Menyatukan skema database FrontEnd dengan Backend, lalu memperbaiki catatan nomor 2 sampai 4.
- Membangun REST API Laravel dengan autentikasi JWT.
- Membuat endpoint presensi masuk dan pulang dengan validasi jarak terhadap lokasi PKL, serta penyimpanan foto.
- Menambahkan endpoint jurnal kegiatan, riwayat, dan rekap.
- Melengkapi dashboard DUDI dan Pembimbing, serta mulai membangun aplikasi mobile Flutter.
