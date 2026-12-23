# PRD — Aplikasi Pengecekan Nilai TKA Sekolah

**Produk:** Portal Hasil Tes Kemampuan Akademik (TKA) 2026  
**Sekolah:** SMK Budi Bakti Ciwidey  
**NPSN:** 20227934  
**Versi dokumen:** 1.1  
**Status:** Draft untuk validasi sebelum development

---

## 1. Ringkasan Produk

Aplikasi web yang dapat dikonfigurasi untuk tingkat SD, SMP, atau SMA/SMK, dengan implementasi awal untuk siswa SMK Budi Bakti Ciwidey melihat hasil TKA 2026 secara mandiri. Siswa memasukkan NISN dan tanggal lahir sebagai verifikasi identitas, kemudian sistem menampilkan nilai per mata uji beserta predikat capaian.

Aplikasi juga menyediakan halaman rekapitulasi publik tanpa login yang menampilkan:
- Siswa dengan jumlah predikat Istimewa terbanyak.
- Siswa dengan nilai rata-rata TKA tertinggi.

Aplikasi bukan sistem penilaian TKA dan tidak mengubah nilai sumber. Aplikasi hanya menyajikan ulang data DKHTKA sekolah dan menghitung statistik turunan secara transparan.

## 2. Latar Belakang dan Masalah

Hasil TKA tersedia dalam dokumen PDF DKHTKA dengan 26 halaman dan 458 peserta. Siswa perlu mencari data masing-masing secara manual. Hal ini kurang praktis, terutama ketika diakses melalui ponsel.

Aplikasi dibutuhkan untuk:
1. Memudahkan siswa menemukan hasilnya.
2. Menyajikan nilai dan predikat per mata uji dengan tampilan yang mudah dipahami.
3. Memberikan gambaran capaian sekolah melalui rekapitulasi.
4. Mengurangi kebutuhan membagikan PDF yang berisi data pribadi seluruh siswa.

## 3. Tujuan dan Indikator Keberhasilan

### Tujuan
- Siswa dapat menemukan hasil TKA menggunakan NISN dan tanggal lahir.
- Hasil ditampilkan akurat sesuai data sumber.
- Predikat Istimewa dan statistik peringkat dihitung konsisten.
- Halaman publik tidak membocorkan NISN atau tanggal lahir.

### Indikator keberhasilan
- Seluruh 458 peserta pada sumber berhasil diimpor dan direkonsiliasi.
- Setiap data hasil dapat ditemukan dengan pasangan NISN dan tanggal lahir yang benar.
- Data nilai dan predikat sumber sama persis dengan PDF.
- Perhitungan jumlah Istimewa dan rata-rata lolos pengujian.
- Halaman utama dan hasil dapat digunakan di perangkat mobile.
- Permintaan pencarian yang gagal tidak mengungkap apakah NISN tertentu terdaftar.

## 4. Pengguna dan Hak Akses

| Aktor | Akses |
|---|---|
| Siswa | Memeriksa hasil dengan NISN dan tanggal lahir; tidak memiliki akun |
| Pengunjung | Melihat rekapitulasi publik tanpa login |
| Admin sekolah (fase pengembangan berikutnya) | Mengelola impor data, koreksi, dan konfigurasi tahun/peraturan |

**MVP:** tidak ada login siswa. Halaman hasil individu hanya dapat diakses setelah verifikasi NISN + tanggal lahir. Kebutuhan panel admin dapat menjadi fase berikutnya, tetapi proses impor awal tetap harus dilakukan melalui mekanisme internal yang aman.

## 5. Ruang Lingkup MVP

### 5.1 Halaman Beranda
- Identitas sekolah, tingkat sekolah, dan tahun TKA.
- Tingkat sekolah ditentukan melalui konfigurasi environment (`.env`), bukan ditulis permanen di kode.
- Form pencarian dengan NISN dan tanggal lahir.
- Tombol “Lihat Nilai”.
- Tautan menuju rekapitulasi sekolah.
- Penjelasan singkat bahwa data hanya untuk peserta TKA sekolah.

### 5.2 Pemeriksaan Hasil Siswa
Input:
- NISN: wajib, 10 digit, disimpan sebagai string agar nol di depan tidak hilang.
- Tanggal lahir: wajib, format tanggal.

Perilaku:
- Validasi format di browser dan server.
- Cari kecocokan kedua data pada database.
- Jika cocok, tampilkan hasil.
- Jika tidak cocok, tampilkan pesan generik: “Data tidak ditemukan atau identitas tidak sesuai. Periksa kembali NISN dan tanggal lahir.”
- Batasi percobaan pencarian dan terapkan rate limiting.

### 5.3 Halaman Hasil
Menampilkan:
- Nama siswa.
- Nama sekolah dan tahun TKA.
- Tiga mata uji wajib.
- Dua mata uji pilihan sesuai data peserta.
- Nilai numerik dengan dua angka desimal.
- Predikat/kategori sumber: Istimewa, Baik, Memadai, atau Kurang.
- Penjelasan cara membaca predikat.
- Tombol **Download PDF Hasil TKA** untuk mengunduh dokumen hasil individual.
- Tombol kembali ke beranda.

### 5.4 Unduh PDF Hasil TKA
- Siswa yang sudah berhasil melewati verifikasi NISN + tanggal lahir dapat mengunduh PDF hasil miliknya.
- PDF hanya berisi data satu siswa, bukan daftar atau dokumen kolektif seluruh peserta.
- Isi PDF minimal: identitas sekolah, tingkat sekolah, tahun TKA, nama siswa, mata uji, nilai, predikat sumber, penanda Istimewa jika berlaku, tanggal/waktu dokumen dibuat, dan keterangan sumber data.
- PDF harus memiliki tampilan rapi untuk kertas A4 dan tetap mudah dibaca saat dibuka di ponsel.
- File dibuat secara dinamis dari data database yang sama dengan halaman hasil agar tidak terjadi perbedaan nilai.
- Unduhan hanya dapat dilakukan melalui session hasil yang sudah terverifikasi; endpoint tidak boleh menerima NISN sebagai parameter URL.
- Header respons menggunakan nama file yang aman, misalnya `hasil-tka-2026-nama-siswa.pdf`, tanpa NISN atau tanggal lahir.
- PDF individual tidak boleh memuat data siswa lain, rekap kelas, atau informasi identitas sensitif siswa lain.

### 5.6 Rekapitulasi Publik
Tidak memerlukan NISN, tanggal lahir, atau login.

Setiap mata uji ditampilkan sebagai baris/kartu tersendiri: nama mata uji, nilai, dan predikat. Nilai kosong atau tanda “-” dari sumber ditampilkan sebagai “Tidak tersedia”, bukan nol.

### 5.4 Rekapitulasi Publik
Tidak memerlukan NISN, tanggal lahir, atau login.

Bagian A — **Siswa dengan Predikat Istimewa Terbanyak**
- Urutkan berdasarkan jumlah mata uji dengan nilai >= 725,00.
- Tampilkan peringkat, nama siswa, dan jumlah mata uji Istimewa.
- Jika seri, tampilkan peringkat yang sama (dense rank/competition rank harus dipilih konsisten; rekomendasi: competition rank 1, 1, 3).
- Jangan tampilkan NISN, tanggal lahir, tempat lahir, atau nomor peserta.

Bagian B — **Rata-rata Nilai TKA Tertinggi**
- Urutkan berdasarkan rata-rata nilai dari seluruh mata uji yang memiliki nilai numerik.
- Tampilkan peringkat, nama siswa, rata-rata dua desimal, dan jumlah mata uji yang dihitung.
- Jika ada nilai kosong, abaikan nilai kosong dari pembilang dan penyebut serta tampilkan jumlah mata uji terhitung.
- Jangan tampilkan NISN, tanggal lahir, tempat lahir, atau nomor peserta.

**Catatan interpretasi:** rata-rata ini adalah statistik ringkasan buatan aplikasi, bukan skor total resmi TKA. Skor TKA dilaporkan per mata uji dan tidak memiliki nilai gabungan resmi. Label halaman harus menyatakan “Rata-rata hitung aplikasi (bukan skor resmi TKA)”.

### 5.7 Penjelasan Predikat
Berdasarkan referensi yang diminta:
- Skala nilai SMA/MA/SMK: 200–800.
- Istimewa: nilai minimal 725,00 untuk setiap mata uji.
- Kategori lain: Baik, Memadai, dan Kurang.
- Batas angka kategori Baik/Memadai/Kurang tidak dinyatakan dalam artikel referensi. Oleh karena itu, aplikasi mengambil label kategori yang sudah tercantum pada PDF sumber dan tidak membuat ambang angka sendiri.
- Jika kategori sumber tidak tersedia, tampilkan “Kategori tidak tersedia” dan jangan menebak.

Sumber: https://www.jagotka.id/blog/nilai-tka-2026-skala-dan-kategori

## 6. Konfigurasi Tingkat Sekolah melalui `.env`

Aplikasi harus dapat digunakan untuk tingkat **SD, SMP, SMA, atau SMK**. Tingkat sekolah dikendalikan melalui environment variable dan tidak boleh di-hardcode di controller atau Blade.

Contoh konfigurasi `.env`:

```dotenv
SCHOOL_NAME="SMK Budi Bakti Ciwidey"
SCHOOL_NPSN="20227934"
SCHOOL_LEVEL="SMK" # pilihan: SD, SMP, SMA, SMK
TKA_YEAR=2026
```

Ketentuan:
- `SCHOOL_LEVEL` hanya menerima `SD`, `SMP`, `SMA`, atau `SMK`.
- Buat konfigurasi terpusat di `config/school.php` yang membaca `env('SCHOOL_LEVEL', 'SMK')`; kode aplikasi membaca `config('school.level')`, bukan memanggil `env()` langsung di luar file config.
- Validasi nilai konfigurasi saat aplikasi dijalankan/deploy. Jika nilainya tidak dikenal, aplikasi harus gagal dengan pesan konfigurasi yang jelas, bukan diam-diam memakai tingkat lain.
- Tingkat sekolah digunakan untuk label UI/PDF dan memilih aturan skala/predikat yang sesuai.
- Jangan menganggap ambang predikat SMA/SMK berlaku untuk SD atau SMP. Aturan nilai harus dipisahkan per jenjang dan tahun, berdasarkan referensi resmi yang telah diverifikasi.
- Untuk dataset saat ini, `SCHOOL_LEVEL=SMK`. Pengaturan ini tidak mengubah data historis yang sudah diimpor.

## 7. Aturan Bisnis

### BR-01 — Identitas siswa
NISN disimpan sebagai `VARCHAR(10)`, bukan integer. Tanggal lahir disimpan sebagai `DATE`. Pencarian hasil harus mencocokkan keduanya.

### BR-02 — Struktur mata uji
Setiap siswa mempunyai tiga mata uji wajib:
1. Bahasa Indonesia
2. Bahasa Inggris
3. Matematika

Setiap siswa dapat memiliki dua mata uji pilihan dengan nama yang bervariasi antar siswa. Nama mata uji pilihan tidak boleh di-hardcode menjadi satu daftar tetap pada tampilan hasil.

### BR-03 — Predikat sumber
Label predikat yang tercetak pada PDF dipertahankan sebagai `source_category`. Nilai numerik asli dipertahankan dengan presisi dua desimal.

### BR-04 — Predikat Istimewa
Sebuah mata uji memperoleh flag Istimewa jika dan hanya jika nilai numeriknya >= 725.00. Flag ini dihitung oleh aplikasi dari skor, bukan diinput manual.

### BR-05 — Jumlah Istimewa siswa
Jumlah Istimewa siswa = jumlah mata uji valid yang memiliki skor >= 725.00. Nilai null tidak dihitung.

### BR-06 — Rata-rata aplikasi
Rata-rata = jumlah semua skor numerik siswa / jumlah mata uji dengan skor numerik. Tidak membagi dengan lima jika ada skor yang tidak tersedia.

### BR-07 — Tidak ada nilai gabungan resmi
Aplikasi harus memberi keterangan bahwa rata-rata merupakan statistik perhitungan aplikasi dan bukan skor total resmi TKA.

### BR-08 — Tidak mengubah data sumber
Nilai, nama mata uji, dan kategori dari PDF tidak boleh diubah melalui proses kalkulasi. Koreksi data hanya boleh dilakukan oleh petugas berwenang dan harus tercatat.

### BR-09 — Data tidak tersedia
Tanda “-” pada PDF dipetakan menjadi `NULL`, bukan 0.

### BR-10 — Privasi
Halaman rekap publik hanya menampilkan nama dan metrik capaian yang diperlukan. Jangan menampilkan NISN, tanggal lahir, nomor peserta, atau data tempat lahir.

## 8. Struktur Data Sumber

PDF DKHTKA yang dilampirkan memiliki:
- 26 halaman.
- 458 peserta (nomor urut 1–458).
- Identitas sekolah: SMK Budi Bakti Ciwidey, NPSN 20227934.
- Kolom identitas: nomor peserta, NISN, nama, tempat/tanggal lahir.
- Nilai wajib: Bahasa Indonesia, Bahasa Inggris, Matematika.
- Nilai pilihan: Pilihan 1 (nama mata uji + nilai), Pilihan 2 (nama mata uji + nilai).
- Predikat capaian dicantumkan bersama nilai.

Tanggal lahir harus dinormalisasi dari teks PDF ke format ISO `YYYY-MM-DD`. Proses ekstraksi PDF harus diverifikasi karena tabel multi-kolom, teks terpotong, dan variasi kapitalisasi nama dapat menyebabkan kesalahan OCR/parsing.

## 9. Kebutuhan Non-Fungsional

- **Keamanan:** HTTPS, CSRF protection, rate limiting, validasi server, query parameterized/Eloquent.
- **Privasi:** jangan menulis NISN/tanggal lahir ke application log; minimalkan data di halaman publik.
- **Performa:** pencarian siswa berdasarkan indeks unik gabungan NISN + tanggal lahir; halaman rekap menggunakan query agregasi atau cache.
- **Responsif:** mobile-first, nyaman pada layar ponsel.
- **Aksesibilitas:** label form jelas, kontras cukup, fokus keyboard terlihat, pesan error dapat dibaca screen reader.
- **Keandalan:** gunakan transaksi database ketika mengimpor batch data; sediakan laporan data gagal impor.
- **PDF:** hasil PDF dibuat dari data database, ukuran A4, dan tidak menyertakan data peserta lain.
- **Konfigurasi:** jenjang sekolah diatur melalui `.env` dan dipusatkan di file config Laravel.
- **Audit:** catat aktivitas impor dan perubahan data admin, bukan kredensial pencarian siswa.

## 10. Kebutuhan Keamanan dan Privasi

- NISN + tanggal lahir adalah verifikasi sederhana, bukan autentikasi kuat. Jangan menyebutnya sebagai perlindungan setara akun.
- Rate limit per IP dan per kombinasi pencarian; gunakan jeda/backoff untuk percobaan berulang.
- Gunakan pesan gagal yang sama untuk NISN tidak terdaftar maupun tanggal lahir tidak cocok.
- Hindari URL yang memuat NISN/tanggal lahir; kirim melalui POST.
- Jangan menyimpan NISN/tanggal lahir dalam query string, analytics, atau log.
- Jangan menyediakan endpoint publik untuk enumerasi siswa.
- Halaman hasil dan endpoint unduh PDF memakai session/temporary signed access atau mekanisme server-side session setelah pencarian berhasil; jangan membuat URL hasil yang mudah ditebak.
- Endpoint unduh PDF harus memeriksa session siswa yang sama dengan record yang akan dicetak.
- Terapkan `Cache-Control: private, no-store` pada PDF individual dan jangan menyimpan PDF individual di direktori publik.
- Terapkan `Cache-Control: no-store` pada halaman hasil.
- Pertimbangkan CAPTCHA hanya jika serangan/penyalahgunaan terdeteksi, agar tidak menghambat siswa normal.
- Tetapkan masa retensi dan pihak sekolah yang bertanggung jawab atas data.

## 11. User Stories dan Acceptance Criteria

### US-01 — Siswa mencari hasil
**Sebagai siswa**, saya ingin memasukkan NISN dan tanggal lahir agar dapat melihat hasil TKA saya.

Kriteria:
- Form menerima NISN 10 digit dan tanggal lahir valid.
- Data cocok menampilkan halaman hasil.
- Data tidak cocok menampilkan pesan generik.
- Data sensitif tidak muncul pada URL.

### US-02 — Siswa membaca hasil
**Sebagai siswa**, saya ingin melihat nilai dan predikat per mata uji.

Kriteria:
- Tiga mata uji wajib tampil.
- Mata uji pilihan mengikuti data siswa.
- Nilai tampil dua desimal.
- Predikat tampil sesuai label sumber.
- Skor >=725.00 diberi penanda Istimewa.
- Nilai null tampil “Tidak tersedia”.

### US-03 — Pengunjung melihat rekap Istimewa
**Sebagai pengunjung**, saya ingin melihat siswa dengan jumlah mata uji Istimewa terbanyak.

Kriteria:
- Tidak perlu login.
- Urutan berdasarkan jumlah skor >=725.00.
- Tidak ada NISN/tanggal lahir/nomor peserta pada tabel.

### US-04 — Pengunjung melihat rata-rata tertinggi
**Sebagai pengunjung**, saya ingin melihat siswa dengan rata-rata hitung tertinggi.

Kriteria:
- Rata-rata dihitung dari skor yang tersedia.
- Dua angka desimal.
- Tabel menampilkan jumlah mata uji yang dihitung.
- Ada disclaimer bahwa rata-rata bukan skor total resmi.

### US-05 — Siswa mengunduh PDF hasil
**Sebagai siswa**, saya ingin mengunduh hasil TKA saya dalam PDF agar dapat menyimpan atau mencetaknya.

Kriteria:
- Tombol unduh hanya tersedia setelah verifikasi berhasil.
- PDF berisi hasil satu siswa saja.
- Isi PDF sama dengan hasil yang tampil di web.
- URL unduhan tidak memuat NISN atau tanggal lahir.
- Pengunjung yang tidak memiliki session hasil tidak dapat mengunduh dokumen.
- PDF dapat dicetak pada ukuran A4 dan terbaca di ponsel.

### US-06 — Sekolah mengatur jenjang
**Sebagai pengelola aplikasi**, saya ingin mengatur tingkat sekolah melalui `.env` agar aplikasi dapat dipakai untuk SD, SMP, SMA, atau SMK.

Kriteria:
- `SCHOOL_LEVEL` menerima nilai SD, SMP, SMA, atau SMK.
- Label tingkat sekolah tampil konsisten pada halaman dan PDF.
- Aturan skala/predikat dipilih berdasarkan jenjang dan tahun.
- Perubahan jenjang tidak mengubah data nilai yang sudah tersimpan.

### US-05 — Data impor terjaga
**Sebagai pengelola**, saya ingin memastikan data PDF masuk dengan benar.

Kriteria:
- Jumlah record dibandingkan dengan jumlah peserta PDF (458).
- NISN unik dan panjangnya tervalidasi.
- Nilai dan kategori dapat ditelusuri kembali ke sumber.
- Data yang gagal parsing dilaporkan, tidak diam-diam diabaikan.

## 12. Di Luar Ruang Lingkup MVP

- Login/registrasi siswa.
- Cetak atau unduh sertifikat resmi.
- Integrasi API pemerintah.
- Pengubahan nilai oleh siswa.
- Penentuan kelulusan.
- Perbandingan nilai lintas sekolah atau lintas tahun.
- Analitik prediktif atau rekomendasi kelulusan.
- Pengelolaan multi-sekolah.

## 13. Risiko dan Hal yang Harus Divalidasi

1. **Rentang kategori:** artikel referensi tidak mempublikasikan batas angka Baik/Memadai/Kurang. Gunakan kategori pada PDF, atau minta aturan resmi tambahan sebelum membuat kalkulator kategori.
2. **Ekstraksi PDF:** verifikasi semua 458 baris, khususnya tanggal lahir, NISN, nama, dua mata uji pilihan, nilai, dan kategori.
3. **Privasi leaderboard:** publikasi nama dan capaian perlu persetujuan/kebijakan sekolah. Jika belum disetujui, gunakan inisial atau nama yang disamarkan.
4. **Rata-rata:** merupakan metrik aplikasi, bukan skor total resmi. Pertimbangkan apakah sekolah ingin menampilkan metrik ini kepada publik.
5. **Kredensial pencarian:** tanggal lahir dan NISN mungkin diketahui pihak lain; rate limiting dan pembatasan akses tetap wajib.

## 14. Referensi

- Dokumen sumber: DKHTKA SMK Tahun 2026, SMK Budi Bakti Ciwidey, NPSN 20227934, 458 peserta, 26 halaman, dicetak 23 Desember 2026.
- Jago TKA, “Nilai TKA 2026: Skala Skor dan Cara Cek Hasil”: https://www.jagotka.id/blog/nilai-tka-2026-skala-dan-kategori
- Skala SMA/SMK 200–800; Istimewa minimal 725,00 per mata uji; kategori Baik/Memadai/Kurang tersedia sebagai label tetapi batas angka kategori tidak dipublikasikan pada referensi tersebut.
