# Portal Hasil TKA 2026 — SMK Budi Bakti Ciwidey

Aplikasi web Laravel untuk menampilkan hasil Tes Kemampuan Akademik (TKA) peserta didik berdasarkan data DKHTKA sekolah. Siswa dapat memeriksa nilai melalui NISN dan tanggal lahir, mengunduh PDF individual, dan pengunjung dapat melihat rekapitulasi sekolah tanpa login. Administrator memiliki panel terpisah untuk pencarian siswa, ekspor CSV, dan staging dokumen sumber.

Dokumen acuan produk dan desain tersedia di [`panduan/prd.md`](panduan/prd.md) dan [`panduan/design.md`](panduan/design.md).

## Fitur

### Portal siswa
- Beranda dengan form pencarian NISN 10 digit dan tanggal lahir.
- Verifikasi dilakukan di server melalui `POST /hasil/cari`; identitas tidak dikirim melalui URL. Lookup mencakup data seluruh tahun TKA yang tersimpan; jika NISN memiliki beberapa tahun, hasil tahun terbaru yang ditampilkan.
- Hasil pribadi menampilkan nilai asli per mata uji, nilai konversi, predikat sumber, penanda Istimewa, dan tautan unduh PDF. Konversi memakai normalisasi linier skala TKA 200–800 untuk SMA/SMK: `25 + (nilai - 200) / 600 × 75`.
- PDF individual berukuran A4 dibuat dari database dan hanya dapat diakses melalui session hasil yang terverifikasi.
- Nilai kosong atau tanda `-` ditampilkan sebagai **Tidak tersedia**, bukan nol.

### Rekapitulasi publik (`/rekapitulasi`)
- Tombol filter tahun TKA dan filter program keahlian/jurusan untuk melihat rekapitulasi tahun dan jurusan tertentu.
- Sepuluh siswa dengan jumlah predikat Istimewa terbanyak.
- Sepuluh siswa dengan rata-rata nilai tertinggi.
- Lima mata pelajaran dengan rata-rata tertinggi dan lima mata pelajaran dengan rata-rata terendah.
- Lima nilai tertinggi untuk masing-masing mata uji wajib: Bahasa Indonesia, Bahasa Inggris, dan Matematika.
- Peringkat seri menggunakan *competition rank*.
- Tidak menampilkan NISN, tanggal lahir, tempat lahir, atau nomor peserta.

### Panel admin
- Login admin melalui `/admin/login` dengan kredensial dari environment.
- Pencarian siswa berdasarkan nama, NISN, atau nomor peserta.
- Filter tahun TKA untuk melihat, mencari, dan mengekspor data tahun tertentu tanpa mencampur data tahun lain.
- Halaman detail siswa menampilkan seluruh nilai dan predikat.
- Ekspor CSV dan PDF untuk siswa terpilih, hasil pencarian, atau seluruh siswa. Format CSV ekspor sama dengan format impor (satu baris per siswa, 19 kolom DKHTKA) sehingga dapat diimpor kembali. Saat ekspor berjalan, halaman menampilkan overlay buram dengan indikator progres sampai berkas selesai diunduh. PDF menggunakan format portofolio/CV A4 portrait, satu siswa satu halaman, dengan identitas sekolah, kartu ringkasan capaian, nilai per mata uji, predikat, dan catatan sumber data. Tombol **Ekspor PDF semua** tidak disediakan; ekspor PDF dilakukan lewat hasil pencarian atau siswa terpilih, maksimal 50 siswa per berkas, dengan overlay progres dan pesan error yang jelas.
- Impor CSV data siswa langsung dari panel admin untuk tahun `TKA_YEAR` aktif. Tersedia unduh contoh format CSV dan panel contoh pengisian kolom; data tahun lain tidak dihapus.
- Impor CSV biodata siswa (format Dapodik: jenis kelamin, program studi/keahlian, nama orang tua, nomor induk, keikutsertaan, pilihan mapel, last update). Data dicocokkan berdasarkan NISN untuk tahun aktif: siswa baru ditambahkan, siswa yang sudah ada diperbarui tanpa mengubah nilai TKA. Tersedia contoh format CSV biodata.
- Hapus seluruh data siswa dan nilai untuk tahun `TKA_YEAR` aktif saja. Tersedia peringatan permanen, konfirmasi browser, dan verifikasi kata sandi admin sebelum transaksi dijalankan; data tahun lain tetap aman.
- Fitur impor CSV (termasuk unduh template) dan hapus data hanya tampil dan dapat diakses saat `MODIFY_DATA=true`; saat `false`, UI disembunyikan dan endpoint mengembalikan 403.
- Unggah PDF DKHTKA ke storage privat sebagai staging. Berkas belum diparsing otomatis dan tidak mengubah data siswa.

## Teknologi

- PHP 8.2+ dan Laravel 12
- MySQL/MariaDB
- Tailwind CSS 4 dan Vite 7
- `barryvdh/laravel-dompdf` untuk PDF
- PHPUnit untuk pengujian

## Kebutuhan Sistem

- PHP 8.2 atau lebih baru dengan ekstensi yang dibutuhkan Laravel
- Composer
- Node.js dan npm
- MySQL atau MariaDB
- Ekstensi PHP `mbstring`, `pdo_mysql`, `dom`, `xml`, dan `fileinfo`

## Instalasi

1. Install dependency PHP dan frontend:

   ```bash
   composer install
   npm install
   ```

2. Salin konfigurasi environment:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Sesuaikan koneksi database dan identitas sekolah di `.env`, lalu jalankan migrasi:

   ```bash
   php artisan migrate
   ```

4. Build aset frontend:

   ```bash
   npm run build
   ```

5. Import data DKHTKA dari CSV yang sudah diverifikasi:

   ```bash
   php artisan tka:import-official-csv
   ```

   Secara default command membaca `panduan/DKHTKA_2026_SMK_BUDI_BAKTI_CIWIDEY.csv` dan memakai tahun dari `TKA_YEAR`. Letak file lain dapat diberikan sebagai argumen, termasuk untuk tahun TKA baru:

   ```bash
   php artisan tka:import-official-csv /path/ke/DKHTKA.csv --expected=458
   ```

   Atur `TKA_YEAR` ke tahun baru sebelum impor. Data tahun lama tidak dihapus; setiap siswa disimpan dengan `tka_year` masing-masing. Gunakan `--expected=0` jika jumlah peserta tidak dibatasi.

6. Jalankan server pengembangan:

   ```bash
   php artisan serve
   ```

   Aplikasi tersedia di `http://127.0.0.1:8000`.

## Konfigurasi `.env`

Contoh konfigurasi sekolah:

```dotenv
SCHOOL_NAME="SMK Budi Bakti Ciwidey"
SCHOOL_NPSN="20227934"
SCHOOL_LEVEL="SMK"
TKA_YEAR=2026

ADMIN_EMAIL=admin@sekolah.sch.id
ADMIN_PASSWORD=ganti-dengan-sandi-kuat
MODIFY_DATA=false
```

| Variabel | Keterangan |
|---|---|
| `SCHOOL_NAME` | Nama sekolah yang tampil di halaman dan PDF |
| `SCHOOL_NPSN` | NPSN sekolah |
| `SCHOOL_LEVEL` | Wajib salah satu dari `SD`, `SMP`, `SMA`, atau `SMK`; nilai lain menggagalkan boot aplikasi |
| `TKA_YEAR` | Tahun pelaksanaan TKA aktif; menentukan tahun data yang diimpor, menjadi default filter/ekspor admin, dan default rekap publik |
| `MODIFY_DATA` | `true` menampilkan dan mengaktifkan impor CSV serta hapus data tahun aktif di panel admin; `false` menyembunyikan dan memblokir fitur tersebut. Default `false`. |
| `ADMIN_EMAIL` | Email login administrator |
| `ADMIN_PASSWORD` | Kata sandi login administrator; kosongkan atau gunakan nilai kuat di production |

Konfigurasi sekolah dibaca melalui `config('school.*')`, bukan pemanggilan `env()` langsung dari controller atau view.

## Data dan Aturan Perhitungan

Dataset awal berisi **458 peserta** dan **2.290 record nilai** (lima slot per peserta). Setiap baris `students` menyimpan `tka_year`, dengan keunikan NISN dan nomor peserta per tahun. Importer memeriksa:

- Header CSV DKHTKA dan jumlah baris sesuai `--expected` (default 458).
- Nomor urut berurutan, NISN 10 digit, field wajib tidak kosong, dan tidak ada NISN/nomor peserta duplikat di dalam file.
- Nomor peserta tidak boleh sudah dipakai NISN lain pada tahun TKA yang sama di database.
- Tanggal lahir berformat `YYYY-MM-DD`.
- Lima pasangan nilai dan predikat per peserta.
- Nilai `-` dan predikat `-` diubah menjadi `NULL`.

Seluruh baris divalidasi lebih dahulu sebelum transaksi database dijalankan. Jika ada satu baris bermasalah, seluruh impor dibatalkan dan daftar nilai ganda/kesalahan beserta nomor baris ditampilkan tanpa mengubah database.

Nilai dan predikat sumber dipertahankan. Penanda **Istimewa** dihitung aplikasi untuk skor `>= 725.00`. Rata-rata adalah statistik hitungan aplikasi, bukan skor total resmi TKA.

Saat impor, `TKA_YEAR` menentukan tahun data. Untuk menambah tahun baru, ubah `TKA_YEAR`, siapkan CSV tahun tersebut, lalu jalankan `tka:import-official-csv`. Data tahun sebelumnya tetap tersimpan dan dapat dibuka melalui filter tahun di panel admin. Impor menolak NISN/nomor peserta yang ganda di dalam file dan nomor peserta yang sudah dipakai NISN lain pada tahun aktif; siswa dengan NISN yang sama pada tahun aktif akan diperbarui tanpa menghapus data biodata. Urutan impor nilai TKA atau biodata tidak memengaruhi data karena keduanya melakukan upsert berdasarkan NISN dan tahun. Record demo tahun aktif (`DEMO-0001`) bila ada juga dihapus. Data dummy dapat dibuat ulang dengan:

Biodata siswa dari CSV Dapodik dapat diimpor dengan:

```bash
php artisan tka:import-biodata --expected=458
```

Command tersebut memperbarui identitas dan biodata siswa berdasarkan NISN pada tahun aktif, menambahkan siswa baru bila NISN belum ada, dan tidak mengubah nilai TKA. Kolom `students` yang ditambahkan: `gender`, `program_studi`, `parent_name`, `nomor_induk`, `keikutsertaan`, `pilihan_1_mapel`, `pilihan_2_mapel`, dan `biodata_updated_at`.

```bash
php artisan tka:demo-seed
```

## Route Utama

| Method | Path | Keterangan |
|---|---|---|
| `GET` | `/` | Beranda dan form pencarian |
| `POST` | `/hasil/cari` | Verifikasi NISN + tanggal lahir |
| `GET` | `/hasil-saya` | Hasil siswa, dilindungi session |
| `GET` | `/hasil-saya/pdf` | Unduh PDF hasil siswa |
| `DELETE` | `/hasil-saya` | Tutup hasil siswa |
| `GET` | `/rekapitulasi` | Rekapitulasi publik |
| `GET` | `/admin/login` | Form login admin |
| `POST` | `/admin/login` | Proses login admin |
| `GET` | `/admin` | Panel admin, dilindungi session admin |
| `GET` | `/admin/students/{student}` | Detail nilai siswa |
| `POST` | `/admin/pdf` | Unggah PDF ke staging privat |
| `POST` | `/admin/import/csv` | Impor CSV siswa untuk tahun `TKA_YEAR` aktif |
| `GET` | `/admin/import/template` | Unduh contoh format CSV impor |
| `POST` | `/admin/import/biodata` | Impor/perbarui biodata siswa dari CSV Dapodik |
| `GET` | `/admin/import/biodata/template` | Unduh contoh format CSV biodata |
| `DELETE` | `/admin/data/active-year` | Hapus data tahun `TKA_YEAR` aktif dengan kata sandi admin |
| `GET` | `/admin/export` | Ekspor CSV |
| `GET` | `/admin/export/pdf` | Ekspor laporan PDF formal |
| `POST` | `/admin/logout` | Keluar dari panel admin |

## Pengujian dan Pemeriksaan

```bash
php artisan test
php artisan view:cache
npm run build
```

Tes mencakup lookup siswa, proteksi session, header `Cache-Control`, PDF route, rekap dan peringkat seri, topik nilai tertinggi, login admin, ekspor CSV/PDF, proteksi CSV injection, dan unggah PDF privat.

## Struktur Penting

```text
app/
  Console/Commands/
    ImportOfficialTkaCsv.php
    ImportTkaCsv.php
    SeedTkaDemo.php
  Http/Controllers/
    HomeController.php
    ResultLookupController.php
    RecapController.php
    AdminAuthController.php
    AdminDashboardController.php
  Http/Middleware/
    RequireAdmin.php
    RequireVerifiedStudent.php
  Models/
    Student.php
    Subject.php
    StudentScore.php
config/
  school.php
resources/views/
  layouts/app.blade.php
  home.blade.php
  results/show.blade.php
  recap/index.blade.php
  admin/login.blade.php
  admin/dashboard.blade.php
  admin/students/show.blade.php
  admin/pdf/students.blade.php
  pdf/student-result.blade.php
database/migrations/
  2026_12_23_000001_create_tka_tables.php
routes/web.php
```

## Keamanan dan Privasi

- Pencarian siswa menggunakan `POST`, CSRF aktif, validasi server, dan rate limit per IP.
- Pesan gagal lookup dibuat generik agar tidak membocorkan keberadaan NISN.
- Session hasil siswa disimpan di server; halaman hasil dan PDF memakai `Cache-Control: no-store, private`.
- Halaman admin dilindungi middleware `admin.auth` dan memakai `Cache-Control: no-store, private`.
- Endpoint PDF tidak menerima ID siswa dari URL.
- PDF unggahan admin disimpan di disk privat, bukan `public/`.
- Ekspor CSV menetralkan sel yang berpotensi menjadi formula spreadsheet dan hanya tersedia untuk admin.
- Jangan menulis NISN atau tanggal lahir ke log aplikasi.

### Checklist production

- Set `APP_ENV=production` dan `APP_DEBUG=false`.
- Gunakan HTTPS dan aktifkan cookie session `secure`.
- Ganti `ADMIN_EMAIL` dan `ADMIN_PASSWORD` dengan kredensial kuat.
- Jangan membagikan file `.env` atau CSV ekspor yang berisi data pribadi.
- Pastikan publikasi nama siswa pada rekap telah mendapat persetujuan sekolah.
- Batasi akses file backup database dan gunakan backup terenkripsi.

## Dokumen Sumber

- DKHTKA SMK Tahun 2026, SMK Budi Bakti Ciwidey, NPSN `20227934`.
- CSV terverifikasi: `panduan/DKHTKA_2026_SMK_BUDI_BAKTI_CIWIDEY.csv`.
- PRD: `panduan/prd.md`.
- Desain: `panduan/design.md`.
