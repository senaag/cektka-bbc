# DESIGN — Aplikasi Pengecekan Nilai TKA Sekolah

**Stack:** Laravel, MySQL, Tailwind CSS  
**Target:** Web responsif, mobile-first  
**Produk:** Portal Hasil TKA 2026 — SMK Budi Bakti Ciwidey  
**Dokumen:** 1.1

---

## 1. Prinsip Desain

1. **Sederhana:** siswa langsung menemukan form pencarian.
2. **Mobile-first:** mayoritas siswa kemungkinan membuka melalui ponsel.
3. **Terpercaya:** tampilkan identitas sekolah, tahun ujian, dan sumber data.
4. **Privat:** tidak ada daftar siswa lengkap atau identitas sensitif di halaman publik.
5. **Akurat:** predikat sumber tidak boleh diganti oleh perkiraan rentang angka.

## 2. Arsitektur Aplikasi

```text
Browser (Siswa / Pengunjung)
        |
        | HTTPS
        v
Laravel Web Application
  |-- Public Home
  |-- Student Result Lookup (POST)
  |-- Student Result View (session protected)
  |-- Individual PDF Download (session protected)
  |-- Public Recap
  |-- Result/Ranking Services
        |
        v
MySQL
  |-- students
  |-- subjects
  |-- student_scores
  |-- import_batches (opsional)
```

### Tanggung jawab layer
- **Routes:** URL dan HTTP method.
- **Controllers:** validasi request dan response.
- **Form Requests:** validasi input.
- **Services:** pencarian, hitung predikat Istimewa, rata-rata, dan rekap.
- **Models:** relasi Eloquent.
- **Views:** Blade + Tailwind CSS.
- **Database:** data peserta dan nilai.

Tidak perlu SPA untuk MVP. Laravel Blade cukup, lebih sederhana untuk deployment dan SEO halaman publik.

## 3. Konfigurasi Jenjang Sekolah melalui `.env`

Contoh `.env`:

```dotenv
SCHOOL_NAME="SMK Budi Bakti Ciwidey"
SCHOOL_NPSN="20227934"
SCHOOL_LEVEL="SMK" # SD | SMP | SMA | SMK
TKA_YEAR=2026
```

Buat `config/school.php`:

```php
<?php

return [
    'name' => env('SCHOOL_NAME', 'Nama Sekolah'),
    'npsn' => env('SCHOOL_NPSN', ''),
    'level' => env('SCHOOL_LEVEL', 'SMK'),
    'tka_year' => (int) env('TKA_YEAR', date('Y')),
];
```

Validasi `SCHOOL_LEVEL` agar hanya menerima `SD`, `SMP`, `SMA`, atau `SMK`. Gunakan `config('school.level')` di seluruh aplikasi, bukan memanggil `env()` langsung dari controller/view.

Buat layanan aturan, misalnya `TkaGradingPolicy`, yang memilih skala dan aturan predikat berdasarkan jenjang serta tahun. Jangan memakai ambang SMA/SMK untuk SD/SMP tanpa dasar aturan resmi yang sesuai. Dataset yang sekarang dilampirkan menggunakan `SCHOOL_LEVEL=SMK`.

## 4. Rancangan Database MySQL

### 3.1 `students`

| Kolom | Tipe | Aturan |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| nisn | CHAR(10) | NOT NULL |
| participant_number | VARCHAR(40) | nullable, unique jika tersedia |
| name | VARCHAR(150) | NOT NULL |
| birth_place | VARCHAR(100) | nullable |
| birth_date | DATE | NOT NULL |
| created_at | TIMESTAMP | |
| updated_at | TIMESTAMP | |

Index:
- UNIQUE (`nisn`) — satu NISN satu peserta dalam satu dataset/tahun.
- INDEX (`nisn`, `birth_date`) — pencarian identitas.

Jika aplikasi akan menyimpan banyak tahun, tambahkan `exam_year` atau tabel `exam_sessions`, lalu gunakan unique (`exam_session_id`, `nisn`).

### 3.2 `subjects`

| Kolom | Tipe | Aturan |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(150) | NOT NULL |
| code | VARCHAR(50) | nullable |
| is_required | BOOLEAN | default false |
| created_at | TIMESTAMP | |
| updated_at | TIMESTAMP | |

Seed mata uji wajib:
- Bahasa Indonesia
- Bahasa Inggris
- Matematika

Mata uji pilihan dibuat/dicocokkan secara dinamis dari nama pada PDF. Hindari membuat kolom `pilihan_1` dan `pilihan_2` pada tabel siswa.

### 3.3 `student_scores`

| Kolom | Tipe | Aturan |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| student_id | BIGINT UNSIGNED | FK students |
| subject_id | BIGINT UNSIGNED | FK subjects |
| score | DECIMAL(6,2) | nullable |
| source_category | ENUM('Istimewa','Baik','Memadai','Kurang') | nullable |
| is_required | BOOLEAN | default false |
| source_order | TINYINT UNSIGNED | 1–5 |
| created_at | TIMESTAMP | |
| updated_at | TIMESTAMP | |

Index/constraint:
- UNIQUE (`student_id`, `source_order`) untuk memastikan maksimal satu nilai per slot.
- INDEX (`subject_id`, `score`).
- FK `student_id` dan `subject_id`.
- `score = NULL` untuk nilai “-”; jangan mengubahnya menjadi 0.

**Catatan kategori:** kolom `source_category` menyimpan label kategori yang tercetak di PDF. Predikat Istimewa juga dapat dihitung dari skor `>= 725.00`. Jika sumber kategori dan hitungan ambang tidak sejalan, tampilkan data sumber dan flag ambang secara terpisah serta masukkan ke laporan audit; jangan diam-diam menimpa data.

### 3.4 `import_batches` (disarankan)
Mencatat file sumber, nama file, waktu impor, jumlah baris dibaca, berhasil, gagal, dan petugas. Jangan menyimpan salinan PDF di folder publik.

## 5. Relasi Eloquent

```php
// Student.php
public function scores()
{
    return $this->hasMany(StudentScore::class);
}

// StudentScore.php
public function student()
{
    return $this->belongsTo(Student::class);
}

public function subject()
{
    return $this->belongsTo(Subject::class);
}

// Subject.php
public function scores()
{
    return $this->hasMany(StudentScore::class);
}
```

## 6. Rancangan Route

```php
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ResultLookupController;
use App\Http\Controllers\RecapController;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::post('/hasil/cari', [ResultLookupController::class, 'lookup'])
    ->middleware('throttle:result-lookup')
    ->name('results.lookup');

Route::get('/hasil-saya', [ResultLookupController::class, 'show'])
    ->middleware('student.result.session')
    ->name('results.show');

Route::get('/hasil-saya/pdf', [ResultLookupController::class, 'downloadPdf'])
    ->middleware('student.result.session')
    ->name('results.pdf');

Route::get('/rekapitulasi', [RecapController::class, 'index'])
    ->name('recap.index');
```

Jangan membuat route seperti `/hasil/{nisn}`. Jangan kirim NISN/tanggal lahir melalui query string.

## 7. Alur Pencarian Hasil

```text
Siswa membuka beranda
       |
       v
Mengisi NISN + tanggal lahir
       |
       v
POST /hasil/cari
       |
       v
Validasi format + rate limit
       |
       v
Cari siswa dengan NISN dan tanggal lahir
       |
       +---- tidak cocok ---> Pesan generik
       |
       v
Simpan student_id pada session server
       |
       v
Redirect ke /hasil-saya
       |
       v
Ambil siswa dan seluruh nilai
       |
       v
Tampilkan hasil per mata uji
```

Setelah pencarian sukses:
- Simpan ID siswa dalam session server, bukan NISN atau tanggal lahir pada URL.
- Gunakan session regeneration setelah verifikasi.
- Tambahkan `Cache-Control: no-store` pada halaman hasil.
- Hapus session hasil ketika siswa menekan “Keluar/Tutup hasil” atau session berakhir.
- Jangan menyimpan input sensitif dalam log.

### Validasi
- `nisn`: required, digits:10.
- `tanggal_lahir`: required, date, format sesuai komponen date input.
- Query harus mencocokkan dua kolom sekaligus.
- Pesan gagal sama untuk NISN salah dan tanggal lahir salah.

## 8. Logika Perhitungan

### 7.1 Flag Istimewa per mata uji

```php
$isIstimewa = $score !== null && $score >= 725.00;
```

Jangan menghitung nilai kosong sebagai nol.

### 7.2 Jumlah Istimewa per siswa

```php
$jumlahIstimewa = $student->scores
    ->filter(fn ($item) => $item->score !== null && $item->score >= 725.00)
    ->count();
```

### 7.3 Rata-rata hitung aplikasi

```php
$nilaiTersedia = $student->scores
    ->pluck('score')
    ->filter(fn ($score) => $score !== null);

$rataRata = $nilaiTersedia->isNotEmpty()
    ? $nilaiTersedia->avg()
    : null;
```

Format dua desimal. Tambahkan keterangan “rata-rata hitung aplikasi, bukan skor total resmi TKA”.

### 7.4 Peringkat
- Rekap Istimewa: `COUNT(score >= 725.00)` descending.
- Rekap rata-rata: `AVG(score)` atas nilai non-null descending.
- Gunakan tie handling konsisten; rekomendasi competition rank.
- Hasil query jangan memuat `nisn`, `birth_date`, `birth_place`, atau `participant_number`.

## 9. Design System Tailwind CSS

### Nuansa visual
- Modern, bersih, ramah siswa, dan tidak terlalu ramai.
- Background utama: slate-50.
- Surface/card: white.
- Teks utama: slate-900.
- Teks sekunder: slate-500.
- Primary: indigo-600 / indigo-700.
- Border: slate-200.
- Radius card: rounded-2xl.
- Shadow: shadow-sm.
- Font: Inter atau system sans-serif.

### Status predikat
Gunakan warna yang konsisten tetapi tetap sertakan teks, bukan warna saja:
- Istimewa: emerald.
- Baik: blue.
- Memadai: amber.
- Kurang: rose.
- Tidak tersedia: slate.

Warna adalah petunjuk visual, bukan pengganti label predikat.

### Komponen
- `AppLayout`
- `SchoolHeader`
- `LookupForm`
- `ScoreCard`
- `ScoreTable`
- `PredicateBadge`
- `RecapTable`
- `InfoNotice`
- `EmptyState`
- `Footer`

## 10. Rancangan Halaman

### 9.1 Beranda `/`

```text
+------------------------------------------------------+
| [Logo Sekolah]  SMK BUDI BAKTI CIWIDEY               |
|                 Portal Hasil TKA 2026                |
+------------------------------------------------------+

             Cek Hasil TKA Anda
   Masukkan NISN dan tanggal lahir untuk
             melihat hasil TKA.

   +----------------------------------------------+
   | NISN                                         |
   | [ 10 digit NISN                           ]  |
   |                                              |
   | Tanggal Lahir                                |
   | [ dd/mm/yyyy                              ]  |
   |                                              |
   | [             LIHAT NILAI                ]   |
   +----------------------------------------------+

   [ Lihat Rekapitulasi Hasil TKA Sekolah ]

   Data ditampilkan berdasarkan DKHTKA sekolah.
+------------------------------------------------------+
| Footer: SMK Budi Bakti Ciwidey | TKA 2026            |
+------------------------------------------------------+
```

Implementasi:
- Form berada di tengah dengan lebar maksimal sekitar 440–520px.
- Input NISN memakai `inputmode="numeric"` dan `maxlength="10"`.
- Input tanggal menggunakan date picker browser atau komponen yang aksesibel.
- Tautan rekap terlihat jelas tetapi bukan tombol utama.

### 9.2 Halaman hasil `/hasil-saya`

```text
+------------------------------------------------------+
| [Logo] SMK BUDI BAKTI CIWIDEY                        |
|        HASIL TES KEMAMPUAN AKADEMIK 2026             |
+------------------------------------------------------+

  Hasil TKA
  Nama Siswa: [Nama siswa]
  Sekolah: SMK Budi Bakti Ciwidey

  MATA UJI WAJIB
  +----------------------+----------------------------+
  | Bahasa Indonesia     | 612.35  [Memadai]           |
  | Bahasa Inggris       | 731.20  [Istimewa]          |
  | Matematika           | 589.40  [Memadai]           |
  +----------------------+----------------------------+

  MATA UJI PILIHAN
  +----------------------+----------------------------+
  | [Mata uji pilihan 1] | 650.20  [Baik]              |
  | [Mata uji pilihan 2] | 520.40  [Memadai]           |
  +----------------------+----------------------------+

  Istimewa diberikan pada skor >= 725.00 per mata uji.
  Kategori lainnya mengikuti kategori pada data sumber.

  [ Download PDF Hasil TKA ]
  [ Kembali ke Beranda ]
+------------------------------------------------------+
```

Tombol **Download PDF Hasil TKA** memanggil route `/hasil-saya/pdf`. Route mengambil `student_id` dari session hasil terverifikasi, bukan dari parameter URL. PDF dibuat untuk satu siswa saja dan tidak disimpan di direktori publik.

Angka di atas hanya contoh layout, bukan data siswa dari PDF.

Pada desktop, gunakan tabel dengan kolom Mata Uji, Nilai, Predikat. Pada ponsel, gunakan kartu/stack agar tidak perlu scroll horizontal.

### 9.3 Rekapitulasi `/rekapitulasi`

```text
+------------------------------------------------------+
| Rekapitulasi Hasil TKA 2026                          |
| SMK Budi Bakti Ciwidey                               |
+------------------------------------------------------+

  Siswa dengan Predikat Istimewa Terbanyak
  ----------------------------------------------------
  # | Nama Siswa                 | Jumlah Istimewa
  1 | Nama Siswa                 | 3 mata uji
  2 | Nama Siswa                 | 2 mata uji
  ...

  Rata-rata Nilai TKA Tertinggi
  ----------------------------------------------------
  # | Nama Siswa       | Rata-rata | Mata uji dihitung
  1 | Nama Siswa       | 654.22    | 5
  ...

  * Rata-rata merupakan hitungan aplikasi, bukan skor
    total resmi TKA.
+------------------------------------------------------+
```

Data nama dan angka di atas hanya placeholder desain. Pada produksi, isi dari database. Pertimbangkan persetujuan sekolah sebelum menampilkan nama siswa secara publik; jika belum disetujui, gunakan nama tersamarkan.

## 11. Struktur Folder Laravel yang Disarankan

```text
app/
  Http/
    Controllers/
      HomeController.php
      ResultLookupController.php
      RecapController.php
    Requests/
      LookupResultRequest.php
  Models/
    Student.php
    Subject.php
    StudentScore.php
    ImportBatch.php
  Services/
    ResultLookupService.php
    ResultStatisticsService.php

resources/
  views/
    layouts/app.blade.php
    home.blade.php
    results/show.blade.php
    recap/index.blade.php
    components/
      school-header.blade.php
      predicate-badge.blade.php
      score-card.blade.php

routes/
  web.php

database/
  migrations/
  seeders/
```

## 12. Strategi Impor Data PDF

Jangan mengandalkan ekstraksi PDF tanpa pemeriksaan manusia. PDF memiliki 458 peserta dalam 26 halaman dan tabel yang memuat dua mata uji pilihan.

Tahapan:
1. Ekstrak tabel menjadi CSV/XLSX staging.
2. Normalisasi NISN sebagai teks 10 digit.
3. Normalisasi tanggal lahir menjadi `YYYY-MM-DD`.
4. Pisahkan tiga mata uji wajib dan dua mata uji pilihan menjadi lima record nilai per siswa.
5. Ubah tanda “-” menjadi `NULL`.
6. Simpan label predikat yang tercetak sebagai `source_category`.
7. Validasi jumlah peserta = 458.
8. Validasi setiap siswa memiliki tiga slot wajib dan dua slot pilihan (slot tetap boleh memiliki skor null jika memang sumber kosong).
9. Deteksi NISN duplikat, tanggal tidak valid, skor di luar skala, dan nama mata uji kosong.
10. Cocokkan sampel data setiap halaman dengan PDF, lalu lakukan rekonsiliasi keseluruhan sebelum publikasi.

Sediakan laporan impor: jumlah dibaca, sukses, gagal, duplikat, dan daftar baris yang perlu diperiksa. Gunakan transaksi database per batch.

## 13. Keamanan Implementasi

- HTTPS wajib.
- CSRF aktif untuk form POST.
- Rate limiter khusus lookup.
- Batasi percobaan per IP; jangan mengunci NISN secara permanen karena dapat disalahgunakan untuk denial-of-service.
- Pesan error generik.
- Session secure, httpOnly, sameSite.
- `Cache-Control: private, no-store` untuk halaman hasil dan unduhan PDF.
- Endpoint PDF memeriksa session hasil; jangan menerima `student_id` atau NISN dari URL.
- Buat PDF secara streaming/response download dan hindari menyimpan file individual di folder publik.
- Jangan masukkan NISN/tanggal lahir ke log, URL, atau analytics.
- Jangan menampilkan data identitas sensitif di rekap.
- Backup database terenkripsi dan batasi akses file backup.
- Jika ada panel admin, wajib autentikasi dan otorisasi.

## 14. Rencana Pengujian

| Area | Kasus uji |
|---|---|
| Lookup | NISN + tanggal lahir benar |
| Lookup | NISN benar, tanggal lahir salah |
| Lookup | NISN tidak ditemukan |
| Lookup | NISN kurang/lebih dari 10 digit |
| Lookup | Percobaan berulang terkena rate limit |
| Result | Tiga mata uji wajib tampil |
| Result | Dua mata uji pilihan tampil sesuai siswa |
| Result | Nilai null tampil Tidak tersedia |
| PDF | Siswa terverifikasi dapat mengunduh PDF individual |
| PDF | Pengunjung tanpa session hasil ditolak |
| PDF | Isi PDF cocok dengan hasil web dan tidak memuat siswa lain |
| PDF | File menggunakan layout A4 dan nama file tanpa NISN/tanggal lahir |
| Config | SCHOOL_LEVEL SD/SMP/SMA/SMK diterima |
| Config | Nilai SCHOOL_LEVEL tidak valid ditolak saat validasi konfigurasi |
| Predicate | 724.99 bukan Istimewa |
| Predicate | 725.00 adalah Istimewa |
| Predicate | 800.00 adalah Istimewa |
| Average | Nilai null tidak masuk penyebut |
| Average | Semua nilai null menghasilkan rata-rata null |
| Recap | Urutan jumlah Istimewa benar |
| Recap | Urutan rata-rata benar |
| Privacy | Rekap tidak memuat NISN/tanggal lahir |
| Privacy | URL hasil tidak memuat input identitas |
| Responsive | Tampilan ponsel dan desktop |

## 15. Tahapan Pengembangan

### Tahap 1 — Persiapan data
- Audit PDF dan hasil ekstraksi.
- Buat CSV staging dan validasi 458 peserta.
- Tetapkan persetujuan sekolah untuk publikasi rekap nama.

### Tahap 2 — Fondasi
- Setup Laravel, MySQL, Tailwind.
- Buat migration, model, relasi, dan seeder mata uji wajib.

### Tahap 3 — Fitur siswa
- Beranda dan form lookup.
- Validasi NISN + tanggal lahir.
- Session hasil dan halaman nilai.

### Tahap 4 — Rekap
- Query jumlah Istimewa.
- Query rata-rata.
- Halaman rekap publik dan disclaimer.

### Tahap 5 — QA dan rilis
- Uji data terhadap PDF.
- Uji keamanan dan rate limiting.
- Uji endpoint PDF: session valid, session kedaluwarsa, isi PDF, dan privasi file.
- Uji mobile.
- Backup, HTTPS, dan deployment.

## 16. Keputusan yang Harus Disetujui Sekolah

1. Apakah nama lengkap siswa boleh ditampilkan pada leaderboard publik? Jika belum ada izin, tampilkan nama tersamarkan.
2. Apakah rata-rata hitung aplikasi boleh dipublikasikan, dengan disclaimer bahwa itu bukan skor resmi TKA?
3. Apakah admin perlu panel web untuk impor/koreksi data pada MVP, atau impor dilakukan melalui command/seeder internal?
4. Apakah kategori sumber pada PDF akan menjadi label utama, dengan ambang Istimewa >=725 sebagai penanda tambahan?

---

## Referensi Aturan Nilai

Jago TKA — https://www.jagotka.id/blog/nilai-tka-2026-skala-dan-kategori

Untuk jenjang SMA/MA/SMK: skala 200–800; Istimewa minimal 725,00 pada setiap mata uji. Batas angka kategori Baik, Memadai, dan Kurang tidak dipublikasikan pada artikel, sehingga desain ini menyimpan kategori yang sudah tercetak di DKHTKA dan tidak mengarang rentang.


## 17. Implementasi Unduh PDF

Rekomendasi implementasi:
- Gunakan paket PDF Laravel yang kompatibel dengan versi Laravel proyek, misalnya `barryvdh/laravel-dompdf`.
- Buat view khusus `resources/views/pdf/student-result.blade.php` dengan layout A4.
- Controller `downloadPdf()` mengambil ID siswa dari session server yang dibuat setelah lookup sukses.
- Muat relasi `scores.subject`, lalu render view PDF.
- Kembalikan response download dengan nama file yang sudah disanitasi.
- Jangan menerima ID siswa dari query/path parameter dan jangan menyimpan PDF individual di `public/`.

Contoh pola controller (sesuaikan namespace dan versi paket):

```php
public function downloadPdf()
{
    $studentId = session('verified_student_id');

    abort_unless($studentId, 403);

    $student = Student::with('scores.subject')->findOrFail($studentId);

    $pdf = Pdf::loadView('pdf.student-result', [
        'student' => $student,
        'school' => config('school'),
    ])->setPaper('a4', 'portrait');

    $safeName = Str::slug($student->name);

    return $pdf->download(
        'hasil-tka-' . config('school.tka_year') . '-' . $safeName . '.pdf'
    );
}
```

Pastikan middleware `student.result.session` juga dipasang pada route unduh. Tambahkan `Cache-Control: private, no-store` pada response. Isi PDF harus sama dengan halaman hasil dan menampilkan nilai/predikat per mata uji, tingkat sekolah, tahun TKA, serta sumber data.

---
version: alpha
name: Gojek
description: |
  Gojek's design system projects a modern, vibrant, and approachable character
  grounded in bold color and purposeful simplicity. The brand embraces a
  confident, energetic aesthetic that communicates innovation and inclusivity,
  with a foundation of dark, sophisticated surfaces paired with bright,
  commanding accent colors. The visual language prioritizes clarity and
  directness—using striking color blocks, generous whitespace, and illustrative
  elements to convey trust and accessibility. The system feels simultaneously
  tech-forward and human-centric, reflecting a super-app designed to solve
  everyday friction across multiple service categories.
source:
  url: "https://www.gojek.com/en-id"
  pagesAnalyzed: 1
  extractedAt: 2026-12-23
  tokensMeasured: true
colors:
  primary: "#101820"
  accent: "#182430"
  surface: "#7CCC6C"
  surface-alt: "#FFFFFF"
  ink: "#FFFFFF"
  body: "#000000"
  hairline: "#D3D3D3"
  accent-1: "#D48BC8"
  accent-2: "#FFAE62"
  neutral-1: "#63666A"
typography:
  display:
    fontFamily: __gotoSansExtended_25e842
    fontSize: 48px
    fontWeight: 800
    lineHeight: 1.33
    letterSpacing: 0.8px
  heading-md:
    fontFamily: __gotoSansExtended_25e842
    fontSize: 28px
    fontWeight: 700
    lineHeight: 1.29
    letterSpacing: 0px
  heading-sm:
    fontFamily: __gotoSansExtended_25e842
    fontSize: 26px
    fontWeight: 700
    lineHeight: 1.38
    letterSpacing: 0px
  heading-xs:
    fontFamily: __rupaSansApp_fbb407
    fontSize: 24px
    fontWeight: 700
    lineHeight: 1.33
    letterSpacing: 0px
  heading-xs-loose:
    fontFamily: __rupaSansApp_fbb407
    fontSize: 24px
    fontWeight: 700
    lineHeight: 1.5
    letterSpacing: 0px
  body-lg:
    fontFamily: __rupaSansApp_fbb407
    fontSize: 18px
    fontWeight: 400
    lineHeight: 1.33
    letterSpacing: 0px
  body-lg-strong:
    fontFamily: __rupaSansApp_fbb407
    fontSize: 18px
    fontWeight: 600
    lineHeight: 1.5
    letterSpacing: 0px
  body-lg-loose:
    fontFamily: __rupaSansApp_fbb407
    fontSize: 18px
    fontWeight: 600
    lineHeight: 1.78
    letterSpacing: 0px
  body-md:
    fontFamily: __rupaSansApp_fbb407
    fontSize: 16px
    fontWeight: 400
    lineHeight: 1.5
    letterSpacing: 0px
  body-md-strong:
    fontFamily: __rupaSansApp_fbb407
    fontSize: 16px
    fontWeight: 600
    lineHeight: 1.5
    letterSpacing: 0px
  button:
    fontFamily: __rupaSansApp_fbb407
    fontSize: 16px
    fontWeight: 400
    lineHeight: 1.25
    letterSpacing: 0px
rounded:
  none: 0px
  xs: 40px
  full: 9999px
spacing:
  xxs: 4px
  xs: 8px
  sm: 16px
  md: 20px
  lg: 24px
  xl: 32px
  xxl: 40px
  xxxl: 48px
  section: 60px
  band: 64px
borderWidths:
  thin: 1px
shadows:
  sm: "rgb(178, 229, 184) 0px 0px 32px 10px"
  md: "rgb(208, 180, 212) 0px 0px 32px 10px"
  lg: "rgba(16, 24, 32, 0.14) 0px 0px 14px 0px"
elevationStrategy: layered-micro
themes:
  derived: light   # the other theme is the site's measured palette
  light:
    bg: "#FBFBFB"
    surface: "#F1F1F1"
    surfaceRaised: "#E9E9E9"
    text: "#111112"
    textMuted: "#737374"
    border: "#D8D8D8"
    accent: "#101820"
    accentFg: "#FFFFFF"
    focusRing: "#101820"
    elevation: shadow
  dark:
    bg: "#0F1011"
    surface: "#7CCC6C"
    surfaceRaised: "#86D078"
    text: "#FFFFFF"
    textMuted: "#000000"
    border: "#D3D3D3"
    accent: "#466A8D"
    accentFg: "#FFFFFF"
    focusRing: "#101820"
    elevation: "border+surface"
  contrastFailures:
    - "dark: muted on bg = 1.1:1 (needs 4.5:1)"
    - "dark: text on surface = 1.96:1 (needs 4.5:1)"
components:
  button-filled:
    typography: "{typography.body-md-strong}"
    textColor: "{colors.ink}"
    height: 44px
    padding: "0px 24px 0px 24px"
    rounded: 96px
    backgroundColor: "rgb(0, 136, 13)"
  button-outline:
    typography: "{typography.button}"
    textColor: "{colors.ink}"
    border: "1px solid rgba(211, 211, 211, 0.24)"
    height: 50px
    padding: "12px 20px 12px 20px"
    rounded: 32px
  card:
    typography: "{typography.body-md}"
    textColor: "{colors.body}"
    boxShadow: "rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgb(178, 229, 184) 0px 0px 32px 10px"
    rounded: "{rounded.xs}"
    backgroundColor: "{colors.surface}"
  card-2:
    typography: "{typography.body-md}"
    textColor: "{colors.body}"
    boxShadow: "rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgb(208, 180, 212) 0px 0px 32px 10px"
    rounded: "{rounded.xs}"
    backgroundColor: "{colors.accent-1}"
  badge-icon:
    textColor: "{colors.ink}"
    padding: "6px 6px 6px 6px"
    fontSize: 28px
    fontFamily: primeicon
    fontWeight: 400
    lineHeight: 1
  footer:
    typography: "{typography.body-md}"
    textColor: "{colors.ink}"
    padding: "64px 0px 64px 0px"
    backgroundColor: "{colors.primary}"
  link:
    typography: "{typography.body-lg-loose}"
    textColor: "{colors.ink}"
    padding: "0px 0px 4px 0px"
  link-sm:
    typography: "{typography.body-md}"
    textColor: "{colors.ink}"
states:
  other-hover:
    target: other
    state: hover
    textColor: "rgb(31, 150, 219)"
  other-focus:
    target: other
    state: focus
    outline: "{colors.body} solid 2px"
    outlineColor: "{colors.body}"
    outlineWidth: 2px
  link-focus:
    target: link
    state: focus
    outline: "{colors.body} solid 2px"
    outlineColor: "{colors.body}"
    outlineWidth: 2px
  link-hover:
    target: link
    state: hover
    textColor: "rgb(86, 86, 86)"
  button-hover:
    target: button
    state: hover
    opacity: 1
    textDecoration: underline
  other-disabled:
    target: other
    state: disabled
    opacity: 0.7
  input-focus:
    target: input
    state: focus
    outline: "{colors.body} auto 1px"
    outlineColor: "{colors.body}"
    outlineWidth: 1px
  link-focus-visible:
    target: link
    state: focus-visible
    outline: "{colors.body} solid 2px"
    outlineColor: "{colors.body}"
    outlineWidth: 2px
  button-focus:
    target: button
    state: focus
    outline: "{colors.body} solid 2px"
    outlineColor: "{colors.body}"
    outlineWidth: 2px
breakpoints:
  - width: 375
    containerWidth: 338
    gridColumns: 4
    navLinksVisible: 0
    menuToggleVisible: true
    headingPx: 26
    bodyPx: 16
    sectionPaddingX: 0
  - width: 768
    containerWidth: 704
    gridColumns: 5
    navLinksVisible: 0
    menuToggleVisible: true
    headingPx: 36
    bodyPx: 16
    sectionPaddingX: 0
  - width: 1024
    containerWidth: 992
    gridColumns: 5
    navLinksVisible: 0
    menuToggleVisible: false
    headingPx: 36
    bodyPx: 16
    sectionPaddingX: 0
  - width: 1280
    containerWidth: 1216
    gridColumns: 5
    navLinksVisible: 0
    menuToggleVisible: false
    headingPx: 48
    bodyPx: 16
    sectionPaddingX: 0
  - width: 1440
    containerWidth: 1376
    gridColumns: 5
    navLinksVisible: 0
    menuToggleVisible: false
    headingPx: 48
    bodyPx: 16
    sectionPaddingX: 0
coverage:
  statesFound: 31
  gradientsFound: 0
  rolesUnassigned: 3
  archetypesUnnamed: 0
  archetypesDetected: 0
  responsiveMeasured: true
  stylesheetsBlocked: true
  semanticRampDeclared: false
---

# Design System Inspired by Gojek

## 1. Visual Theme & Atmosphere

Gojek's design system projects a modern, vibrant, and approachable character grounded in bold color and purposeful simplicity. The brand embraces a confident, energetic aesthetic that communicates innovation and inclusivity, with a foundation of dark, sophisticated surfaces paired with bright, commanding accent colors. The visual language prioritizes clarity and directness—using striking color blocks, generous whitespace, and illustrative elements to convey trust and accessibility. The system feels simultaneously tech-forward and human-centric, reflecting a super-app designed to solve everyday friction across multiple service categories.

**Key Characteristics:**
- Bold, high-contrast color blocking over layered shadows
- Vibrant accent green (`#00880D`) as the primary CTA driver
- Dark, confident primary surface (`#101820`) establishing brand authority
- Generous spacing and breathing room for visual calm
- Pill-shaped CTAs and rounded cards emphasizing friendliness
- Illustration-forward hero sections with real people and motion
- Minimal ornamentation; emphasis on functional elegance

## 2. Color Palette & Roles

### Primary
- **Primary / Brand** (`{colors.primary}` — `#101820`): Core brand color used for primary text, brand mark, active states, and deep grounding on dark-mode surfaces. Conveys authority and trust.

### Accent Colors
- **Green CTA** (`#00880D`): High-energy, action-driving green used exclusively on primary buttons and critical interactive elements. The brand's most recognizable accent, commanding user attention.
- **Accent Secondary** (`{colors.accent}` — `#182430`): Subtle shift from primary, used in hero bands and secondary-hierarchy surfaces.
- **Accent Decorative Pink** (`{colors.accent-1}` — `#D48BC8`): Illustration accent; decorative only, no functional role.
- **Accent Decorative Orange** (`{colors.accent-2}` — `#FFAE62`): Illustration accent; decorative only, no functional role.

### Interactive
- **Active / Link Hover** (`#1F96DB`): Blue used in hover states to signal interactivity and change of state on links.

### Neutral Scale
- **Surface Green** (`{colors.surface}` — `#7CCC6C`): Card and panel background, adding visual warmth and energy while maintaining readability.
- **Surface Alt / Ink** (`{colors.surface-alt}` — `#FFFFFF`): Primary text ink and alternating section backgrounds, providing maximum contrast and readability.
- **Body Text** (`{colors.body}` — `#000000`): Deep, dark body copy ensuring accessibility and legibility on light backgrounds.
- **Secondary Text** (`{colors.neutral-1}` — `#63666A`): Muted text for secondary information, metadata, and de-emphasized copy.

### Surface & Borders
- **Hairline / Border** (`{colors.hairline}` — `#D3D3D3`): Minimal 1px dividers and subtle borders; used sparingly to avoid visual clutter.

### Semantic / Status
No explicit error, success, warning, or info states are declared by the site. Status colors (if needed) should be inferred from context or added through extension.

## 3. Typography Rules

### Font Family
**Primary Font: gotoSansExtended**
- Stack: `gotoSansExtended, -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif`
- Role: Display and heading-level hierarchy, emphasizing brand personality.

**Secondary Font: rupaSansApp**
- Stack: `rupaSansApp, -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif`
- Role: Body, navigation, buttons, and all functional text; warm, accessible, and human-scaled.

### Hierarchy

| Role | Font | Size | Weight | Line Height | Letter Spacing | Notes |
|---|---|---|---|---|---|---|
| Display | gotoSansExtended | 48px | 800 | 1.33 | 0.8px | Hero headlines; maximum impact and brand presence |
| Heading XS | rupaSansApp | 24px | 700 | 1.33 | 0px | Section subheadings; moderate emphasis |
| Heading XS (Loose) | rupaSansApp | 24px | 700 | 1.5 | 0px | Section subheadings with extra breathing room |
| Heading MD | gotoSansExtended | 28px | 700 | 1.29 | 0px | Card headlines and intermediate emphasis |
| Heading SM | gotoSansExtended | 26px | 700 | 1.38 | 0px | Subsection headers |
| Body LG | rupaSansApp | 18px | 400 | 1.33 | 0px | Large descriptive text and introductory copy |
| Body LG Strong | rupaSansApp | 18px | 600 | 1.5 | 0px | Emphasized large copy, feature callouts |
| Body LG Loose | rupaSansApp | 18px | 600 | 1.78 | 0px | Large copy with generous line height for readability |
| Body MD | rupaSansApp | 16px | 400 | 1.5 | 0px | Standard body copy, links, default text |
| Body MD Strong | rupaSansApp | 16px | 600 | 1.5 | 0px | Emphasized standard copy, inline highlights |
| Button | rupaSansApp | 16px | 400 | 1.25 | 0px | CTA and button labels |

### Principles
- **Weight hierarchy over size**: Bold weights (600–800) signal importance without enlargement, maintaining spatial economy.
- **Generous line height on body**: 1.5× minimum ensures readability and approachability, especially on mobile.
- **Tight leading on headings**: Condensed line height (1.29–1.38) on display and heading roles maximizes visual impact.
- **Brand personality through extended sans**: gotoSansExtended on headlines conveys confidence; rupaSansApp on body maintains warmth and humanity.
- **Positive letter-spacing on display**: 0.8px tracking on the 48px display adds sophistication and control.

## 4. Component Stylings

### Buttons

**Primary / Filled CTA**
- **Font**: `{typography.body-md-strong}` (16px, weight 600, rupaSansApp)
- **Background**: `#00880D` (high-saturation green)
- **Text Color**: `#FFFFFF` (white)
- **Padding**: `0px 24px`
- **Height**: `44px`
- **Border Radius**: `{rounded.full}` (96px / pill-shaped)
- **Border**: `0px`
- **Box Shadow**: None
- **Hover State**: Background shifts to `#68B631`, text remains white; underline decoration applied
- **Focus State**: `2px solid #000000` outline
- **Disabled State**: Opacity `0.7`
- **Usage**: Primary calls-to-action; "Explore Careers", "Scale with us", booking flows

**Secondary / Outline Button**
- **Font**: `{typography.body-md}` (16px, weight 400, rupaSansApp)
- **Background**: Transparent / `rgba(0, 0, 0, 0)`
- **Text Color**: `#FFFFFF`
- **Padding**: `12px 20px`
- **Height**: `50px`
- **Border**: `1px solid rgba(211, 211, 211, 0.24)` (subtle hairline with low opacity)
- **Border Radius**: `{rounded.xs}` (32px)
- **Box Shadow**: None
- **Hover State**: Border shifts to `#1EAE DB` (cyan), background remains transparent
- **Focus State**: `2px solid #000000` outline, border becomes `#000000`, `2px` width
- **Usage**: Secondary actions, supplementary CTAs, form submissions

### Cards & Containers

**Card Default**
- **Background**: `{colors.surface}` (`#7CCC6C` — bright green)
- **Text Color**: `{colors.body}` (`#000000`)
- **Padding**: `0px` (edge-to-edge layout)
- **Height**: `358px` (measured; square-ish aspect)
- **Width**: `357px` (measured; square-ish aspect)
- **Border Radius**: `{rounded.xs}` (40px; rounded corners, not fully pill)
- **Border**: `0px`
- **Box Shadow**: `rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgb(178, 229, 184) 0px 0px 32px 10px` (soft glow, light green shadow)
- **Font**: `{typography.body-md}` (16px, weight 400)
- **Usage**: Award/testimonial cards, content panels

**Card Variant (Pink)**
- **Background**: `#D48BC8` (decorative pink accent)
- **Text Color**: `#000000`
- **Padding**: `0px`
- **Height**: `358px`
- **Width**: `357px`
- **Border Radius**: `{rounded.xs}` (40px)
- **Box Shadow**: `rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgb(208, 180, 212) 0px 0px 32px 10px` (soft mauve shadow)
- **Font**: `{typography.body-md}` (16px, weight 400)
- **Usage**: Accent/feature cards; carousel or grid alternation

### Inputs & Forms

**Input Field (Base)**
- **Font**: `{typography.body-md}` (16px, weight 400, rupaSansApp)
- **Background**: Typically light or transparent (not explicitly extracted)
- **Text Color**: `#000000` or inherited
- **Border**: `1px solid` (default border width thin)
- **Border Radius**: Not explicitly measured; assume `{rounded.none}` (0px) unless otherwise styled
- **Padding**: Not explicitly extracted; default form padding assumed
- **Focus State**: `outline: 2px solid #000000` OR `box-shadow: rgb(33, 150, 243) 0px 0px 1px` (blue glow variant), `border-color: #000000`, `border-width: 1px`
- **Disabled State**: Not explicitly extracted; assume opacity `0.7` per disabled pattern
- **Usage**: Search, form submission, user input

### Navigation

**Link (Primary / Footer)**
- **Font**: `{typography.body-lg-strong}` (18px, weight 600, rupaSansApp)
- **Text Color**: `#FFFFFF`
- **Background**: Transparent
- **Padding**: `0px` bottom padding `4px` (subtle baseline adjustment)
- **Border**: `0px`
- **Border Radius**: `{rounded.none}` (0px)
- **Height**: `36px`
- **Hover State**: Text color shifts to `#565656` (dark gray) or `#1F96DB` (blue); `text-decoration: underline` applied
- **Focus State**: `2px solid #000000` outline or `1px solid #000000` outline
- **Usage**: Footer navigation, secondary links, in-page anchors

**Link (Smaller)**
- **Font**: `{typography.body-md}` (16px, weight 400, rupaSansApp)
- **Text Color**: `#FFFFFF`
- **Background**: Transparent
- **Padding**: `0px`
- **Border**: `0px`
- **Border Radius**: `{rounded.none}` (0px)
- **Height**: `32px`
- **Hover State**: Text color shifts to `#565656`; optional `background: #FFFFFF`, `text-decoration: none` variant
- **Focus State**: `1px solid #000000` outline
- **Usage**: Menu links, breadcrumbs, nested navigation

### Badge

**Icon Badge**
- **Font**: primeicon, 28px, weight 400
- **Text Color**: `#FFFFFF`
- **Background**: Transparent / `rgba(0, 0, 0, 0)`
- **Padding**: `6px`
- **Border**: `0px`
- **Border Radius**: `{rounded.none}` (0px; no rounding on icon badges)
- **Box Shadow**: None
- **Usage**: Icon indicators, award badges, status icons in carousel or grid

### Footer

**Footer Container**
- **Font**: `{typography.body-md}` (16px, weight 400, rupaSansApp)
- **Background**: `#101820` (primary brand color; dark, authoritative)
- **Text Color**: `#FFFFFF`
- **Padding**: `{spacing.band}` (64px top and bottom)
- **Width**: Full width
- **Border Radius**: `{rounded.none}` (0px; edge-to-edge)
- **Height**: Measured as `733px` (varies by content)
- **Usage**: Site footer with links, social, legal copy

## 5. Layout Principles

### Spacing System

**Base Unit**: `{spacing.xs}` = 8px

**Scale**:
- `{spacing.xxs}` = 4px — micro spacing: icon padding, inline element gaps
- `{spacing.xs}` = 8px — tight margins, small component gaps
- `{spacing.sm}` = 16px — standard padding and margins on form elements, small sections
- `{spacing.md}` = 20px — comfortable padding on cards and containers
- `{spacing.lg}` = 24px — larger element spacing, card headers
- `{spacing.xl}` = 32px — section breaks, feature spacing
- `{spacing.xxl}` = 40px — major section offsets
- `{spacing.xxxl}` = 48px — rhythm breaks between major sections
- `{spacing.section}` = 60px — pronounced section boundaries
- `{spacing.band}` = 64px — full-width banner and footer top/bottom padding

**Usage Context**:
- Component internal padding: `{spacing.md}` (cards), `{spacing.sm}` (inputs)
- Gaps between sibling components: `{spacing.lg}` to `{spacing.xl}`
- Section top/bottom: `{spacing.section}` to `{spacing.band}`
- Whitespace breathing on hero: `{spacing.band}` (64px) on hero padding-y

### Grid & Container

**Max Content Width**: `1216px` at 1280px viewport; scales to `1376px` at 1440px

**Column Strategy**: 5-column responsive grid observed across all breakpoints where nav is fully rendered. Mobile (375px) renders single-column layout; tablet (768px) also single-column with adjusted content width (`704px`).

**Section Patterns**:
- Full-width hero: Image + overlay with text, `{spacing.band}` padding-y
- Card carousel: Horizontal scroll or flex grid, with section padding containing the track
- Text-centric section: Centered content column with `{spacing.section}` or `{spacing.band}` vertical rhythm
- Alternating bands: Dark (`#101820`) and light (`#FFFFFF`) or colored (`#7CCC6C`) sections, full-width, stacked vertically

### Whitespace Philosophy

Gojek's system prioritizes visual breathing room and calm hierarchy. Generous `{spacing.band}` gutters between major sections create rhythm and prevent cognitive overload. Component-level padding is moderate (`{spacing.md}`, `{spacing.lg}`) to avoid cramping, while micro-spacing (`{spacing.xs}`, `{spacing.xxs}`) is used only within dense layouts (badges, icon margins). The overall effect is uncluttered and inviting.

### Border Radius Scale

- `{rounded.none}` = 0px — sharp edges on images, overlays, badges, footer
- `{rounded.xs}` = 40px — card corners, medium container rounding (friendly, not extreme)
- `{rounded.full}` = 9999px — button/pill shapes; extreme rounding for CTAs, signaling interactivity and approachability

**Component Applications**:
- Images: `{rounded.none}` (crisp, edge-to-edge)
- Cards & panels: `{rounded.xs}` (40px; rounded but not pill-shaped)
- Primary buttons: `{rounded.full}` (96px+ — fully pill-shaped)
- Secondary buttons: `{rounded.xs}` (32px — moderate rounding)
- Badges & icons: `{rounded.none}` (sharp; decorative elements)

## 6. Depth & Elevation

| Level | Treatment | Use |
|---|---|---|
| Flat (Base) | No shadow | Footer, text blocks, header nav |
| Micro Lift (Card Glow) | `rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgb(178, 229, 184) 0px 0px 32px 10px` | Green cards, award panels; soft glow, barely-there lift |
| Accent Lift (Pink Glow) | `rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgb(208, 180, 212) 0px 0px 32px 10px` | Pink accent cards; mauve-tinted halo |
| Standard Depth (Dark Overlay) | `rgba(16, 24, 32, 0.14) 0px 0px 14px 0px` | Custom overlays, modals, focus states |

**Elevation Strategy**: The system employs a **color-blocking depth model** rather than traditional stacked shadows. Depth is primarily conveyed through surface-color changes (green, pink, white, dark backgrounds) and subtle color-tinted glows. Shadows are barely perceptible (14–32px blur with low opacity) and serve as a soft halo or glow rather than a hard drop shadow. This creates a modern, flat-yet-layered aesthetic that feels contemporary and accessible.

### Opacity Levels

- **100%** (1.0) — Default, fully opaque (all text, primary surfaces)
- **80%** (0.8) — Hover overlay reduction on some interactive elements
- **20%** (0.2) — Subtle border opacity on outline buttons: `rgba(211, 211, 211, 0.20)`; reduced visibility for minimal visual weight
- **0%** (0.0) — Transparent backgrounds (outline buttons, links)

**Disabled state**: Opacity reduced to `0.7` (70%) to signal unavailability without removing the element.

### Z-index / Layering

- **Base** = `1` — Default flow, standard components
- **Dropdown** = `10` — Cascading menus, tooltips
- **Dropdown** = `20` — Secondary dropdown tier
- **Dropdown** = `50` — Tertiary or deeper nested dropdowns
- **Dropdown** = `99` — High-level overlays, popovers
- **Sticky** = `999` — Fixed navigation, sticky headers, persistent UI above page content

**Stacking Strategy**: A sparse, intentional layering model. Most interactive elements cluster at z-index 1–50 for menus and transient UI; sticky nav and persistent chrome rises to 999. This avoids z-index wars and maintains predictable stacking order.

## 7. Do's and Don'ts

### Do

- **Lead with the green CTA** (`#00880D`). It is the brand's most recognizable and energetic color; use it on primary buttons and high-priority actions.
- **Apply generous spacing** between sections using `{spacing.section}` and `{spacing.band}` to create visual calm and hierarchical rhythm.
- **Use pill-shaped buttons** (`{rounded.full}`) for primary CTAs to signal approachability and interactivity.
- **Layer depth through color**, not shadows. Shift surface colors (green → pink → white → dark) to establish depth; keep shadows soft and barely-there.
- **Pair gotoSansExtended headlines with rupaSansApp body** to balance boldness with warmth and accessibility.
- **Apply 1.5× line height minimum** on body copy to ensure mobile readability and cognitive comfort.
- **Keep borders minimal and hairline-thin**. Use `{colors.hairline}` (`#D3D3D3`) sparingly; prefer color blocking over visible dividers.
- **Center hero content and use full-width imagery** to maximize impact on first impression.
- **Establish focus outlines** (`2px solid #000000`) on all interactive elements for keyboard navigation and accessibility.

### Don't

- **Avoid stacking multiple shadows**. The system uses color-based depth; multiple drop shadows appear dated and cluttered.
- **Don't use the decorative accents** (`#D48BC8`, `#FFAE62`) outside illustration contexts; they are brand playfulness, not functional colors.
- **Don't reduce spacing below `{spacing.sm}` (16px)** on mobile. The system prioritizes breathing room; cramping signals poor design.
- **Avoid fine typography under 16px** on body copy, especially on mobile. Minimum 16px with 1.5× line height ensures accessibility.
- **Don't apply rounded corners to images or overlays.** `{rounded.none}` keeps photography crisp and intentional.
- **Don't use outline buttons as primary CTAs.** The filled green button is the established primary pattern; outlines are secondary actions only.
- **Avoid high-opacity shadows or drop effects.** Keep shadows soft and barely-there (`rgba(0,0,0,0.14)` maximum); the brand aesthetic is modern, not dimensional.
- **Don't skip focus states.** Every button, link, and input must declare a `2px solid #000000` outline or equivalent focus indicator.
- **Don't mix heading fonts loosely.** gotoSansExtended is for brand moments (display, headlines); rupaSansApp is for everything else. Consistency reinforces identity.

## 8. Responsive Behavior

### Breakpoints

| Viewport | Content Width | Grid Columns | Visible Nav Links | Menu Toggle | Display (H1) | Body Text | Section Padding-X | Key Changes |
|---|---|---|---|---|---|---|---|---|
| 375px (Mobile) | 338px | 4 | 0 | Yes | 26px | 16px | 0px | Single-column layout, hamburger nav, compact display type |
| 768px (Tablet) | 704px | 5 | 0 | Yes | 36px | 16px | 0px | Wider content column, display type enlarges, still hamburger nav |
| 1024px (Small Desktop) | 992px | 5 | No | No | 36px | 16px | 0px | Horizontal nav revealed, full menu visible, no toggle |
| 1280px (Desktop) | 1216px | 5 | No | No | 48px | 16px | 0px | Maximum content width, display type at full 48px |
| 1440px+ (Large Desktop) | 1376px | 5 | No | No | 48px | 16px | 0px | Content width cap; layout stable |

**Collapse Points**:
- **Navigation toggles at 1024px**: Below 1024px, horizontal nav collapses to hamburger menu; above 1024px, full horizontal nav displays.
- **Display type grows from 26px (mobile) → 36px (tablet) → 48px (desktop)**: Progressive headline enlargement improves visual hierarchy on larger screens.
- **Content padding remains 0px** across all breakpoints; full-width sections with internal gutters manage margin.
- **Body text stays 16px** uniformly; line height adjusts if needed but size does not compress.

### Touch Targets

**Minimum touch target size**: 44px height × 24px width (observed on primary buttons). Links and interactive elements should maintain at least 44px × 44px for safe mobile tapping.

- Buttons: 44–50px height minimum
- Links: 36px minimum height; wider on mobile-critical UI
- Form inputs: 50px+ height for comfortable interaction
- Icon badges: 28px × 28px minimum; padding ensures safe tap zones

### Collapsing Strategy

- **Mobile (375–768px)**: Single-column stacked layout. Hero full-width. Card carousels become horizontal scroll. Nav collapses to hamburger. Display type reduces to 26–36px.
- **Tablet (768–1024px)**: Wider single column (`704px`). Carousels may transition to 2-column grid. Nav still collapsed but content area expands. Display type at 36px.
- **Desktop (1024px+)**: 5-column grid enabled. Horizontal nav visible. Card grids display 2–3 columns. Content max-width `1216–1376px`. Display type at full 48px.
- **Spacing rhythm consistent**: Vertical spacing (`{spacing.section}`, `{spacing.band}`) does not reduce; horizontal padding removes instead (edge-to-edge gutters on mobile, centered columns on desktop).

## 9. Agent Prompt Guide

### Quick Color Reference

- **Primary CTA button fill**: Green (`#00880D`)
- **Brand anchor / heading underlay**: Dark Primary (`{colors.primary}` — `#101820`)
- **Card backgrounds**: Bright green (`{colors.surface}` — `#7CCC6C`) or pink accent (`#D48BC8`)
- **Body text**: Black (`{colors.body}` — `#000000`)
- **Secondary text**: Neutral gray (`{colors.neutral-1}` — `#63666A`)
- **Background (light sections)**: White (`{colors.surface-alt}` — `#FFFFFF`)
- **Borders & hairlines**: Light gray (`{colors.hairline}` — `#D3D3D3`)
- **Link hover**: Cyan blue (`#1F96DB`)
- **Decorative accents**: Pink (`#D48BC8`), Orange (`#FFAE62`) — illustration only, not functional

### Iteration Guide

1. **Establish a 64px spacing grid** (`{spacing.band}`). Major sections should respect full-band rhythms (top/bottom padding 64px) for consistency and breathing room.
2. **Lead all primary CTAs with the green button** (`#00880D`, pill-shaped, 44px height, `{typography.body-md-strong}`). No exceptions for brand visibility.
3. **Pair typography faithfully**: Headlines in gotoSansExtended (bold, 48px display down to 24px), body in rupaSansApp (400–600 weight, 16–18px, 1.5× line height).
4. **Apply color-based depth, not shadows**: Layer surfaces by color (dark → white → green → pink). Keep shadows (if any) soft and color-tinted (glow effect, not drop shadow).
5. **Keep borders hairline and sparse** (`1px solid #D3D3D3`). Prefer color transitions over visible dividers; borders add visual noise.
6. **On mobile, reduce display type to 26px; ensure 1.5× line height minimum** on all body copy for accessibility and legibility on small screens.
7. **Responsive nav collapses at 1024px** to hamburger menu. Ensure full horizontal menu is visible and functional only on `1024px+` viewports.
8. **Card corners always rounded** (`{rounded.xs}` = 40px for cards; `{rounded.full}` = 96px for buttons). Images and overlays remain sharp (`{rounded.none}`).
9. **Focus states are non-negotiable**: `2px solid #000000` outline on all interactive elements. Test keyboard navigation on every new component.
10. **Illustration and decorative elements use pink and orange accents** (`#D48BC8`, `#FFAE62`). Never apply these to functional UI; they are brand playfulness only.

## 10. Known Gaps

- **Interaction states partially inferred**: While hover, focus, and disabled states were extracted from stylesheets, some edge cases (e.g., long-press on mobile, loading spinners, skeleton states) were not observed and are not documented. Implement these following WCAG AA standards.
- **No semantic status colors**: The site does not declare error, success, warning, or info states. If status indicators are needed, extend the system with semantic tokens (e.g., `#EF4444` for error, `#10B981` for success).
- **Gradients and decorative meshes not found**: The extraction detected no gradients, background meshes, or blended overlays. The system uses flat color blocking only.
- **3 colors without assigned roles**: `{colors.accent-1}` (`#D48BC8`), `{colors.accent-2}` (`#FFAE62`), and secondary brand accent (`{colors.accent}` — `#182430`) lack explicit functional roles in the UI. They appear as illustration accents or hero overlays only; treat as decorative.
- **Limited component coverage**: Only 1 page analyzed (homepage). Components behind authentication (account pages, service-specific flows) were not visited. Interaction patterns in those surfaces may differ.
- **Cross-origin stylesheets unreadable**: Some CSS may have been unavailable due to CORS restrictions. Undocumented properties or edge-case behaviors may exist in unmeasured surfaces.
- **Dark mode not observed**: The site presents one visual theme (dark nav + light/colored sections). If a dark-mode variant exists, it was not extracted; treat this document as the single source of truth for the measured theme.
- **Motion and animation**: No transition timings, easing functions, or keyframe animations were extracted. Implement accessibility-conscious motion (prefers-reduced-motion) following modern best practices.
- **Accessibility details incomplete**: While focus states were observed, screen-reader markup, ARIA roles, and semantic HTML patterns were not fully analyzed. Refer to WCAG 2.1 AA standards for comprehensive accessibility implementation.