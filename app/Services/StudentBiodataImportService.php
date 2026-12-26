<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Support\Facades\DB;

class StudentBiodataImportService
{
    public const HEADERS = [
        'Cek', 'NISN', 'Nama Peserta', 'Keikutsertaan', 'Mata Pelajaran Pilihan 1',
        'Mata Pelajaran Pilihan 2', 'Program Studi/Keahlian', 'Jenis Kelamin (L/P)',
        'Tempat Lahir', 'Tanggal Lahir (DD-MM-YYYY)', 'Nama Orang Tua', 'Nomor Induk', 'Last Update',
    ];

    private const REQUIRED_FIELDS = [
        'NISN', 'Nama Peserta', 'Keikutsertaan', 'Mata Pelajaran Pilihan 1',
        'Mata Pelajaran Pilihan 2', 'Program Studi/Keahlian', 'Jenis Kelamin (L/P)',
        'Tempat Lahir', 'Tanggal Lahir (DD-MM-YYYY)', 'Nama Orang Tua', 'Nomor Induk', 'Last Update',
    ];

    public function import(string $path, int $tkaYear, int $expectedRows = 0, string $operator = 'admin', ?string $sourceName = null): array
    {
        if ($tkaYear < 2000 || $tkaYear > 2100) {
            throw new StudentBiodataImportException(['TKA_YEAR tidak valid: '.$tkaYear]);
        }
        if (! is_file($path) || ! ($handle = @fopen($path, 'r'))) {
            throw new StudentBiodataImportException(['File CSV biodata tidak ditemukan atau tidak dapat dibaca.']);
        }

        $headers = fgetcsv($handle, null, ',', '"', '');
        if (isset($headers[0])) {
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        }
        if ($headers !== self::HEADERS) {
            fclose($handle);
            throw new StudentBiodataImportException(['Header CSV biodata tidak sesuai. Gunakan contoh format CSV biodata yang tersedia.']);
        }

        $rows = [];
        $nisnLines = [];
        $nomorIndukLines = [];
        $errors = [];
        $line = 1;

        while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $line++;
            if ($values === [null] || (count($values) === 1 && trim((string) $values[0]) === '')) {
                continue;
            }
            if (count($values) !== count(self::HEADERS)) {
                $errors[] = "Baris {$line}: jumlah kolom tidak sesuai (".count($values).' kolom, seharusnya '.count(self::HEADERS).').';
                continue;
            }
            $row = array_combine(self::HEADERS, $values);
            $row['__line'] = $line;

            foreach (self::REQUIRED_FIELDS as $field) {
                if (trim((string) $row[$field]) === '') {
                    $errors[] = "Baris {$line}: kolom {$field} kosong.";
                }
            }

            if ($row['NISN'] !== '') {
                if (! preg_match('/^\d{10}$/', $row['NISN'])) {
                    $errors[] = "Baris {$line}: NISN {$row['NISN']} harus 10 digit.";
                }
                $nisnLines[$row['NISN']][] = $line;
            }
            if ($row['Nomor Induk'] !== '') {
                $nomorIndukLines[$row['Nomor Induk']][] = $line;
            }
            if ($row['Tanggal Lahir (DD-MM-YYYY)'] !== '') {
                $birthDate = \DateTimeImmutable::createFromFormat('!d-m-Y', $row['Tanggal Lahir (DD-MM-YYYY)']);
                if (! $birthDate || $birthDate->format('d-m-Y') !== $row['Tanggal Lahir (DD-MM-YYYY)']) {
                    $errors[] = "Baris {$line}: tanggal lahir {$row['Tanggal Lahir (DD-MM-YYYY)']} tidak valid.";
                }
            }
            if ($row['Last Update'] !== '') {
                $updatedAt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $row['Last Update']);
                if (! $updatedAt || $updatedAt->format('Y-m-d H:i:s') !== $row['Last Update']) {
                    $errors[] = "Baris {$line}: Last Update {$row['Last Update']} tidak valid.";
                }
            }
            if ($row['Jenis Kelamin (L/P)'] !== '' && ! in_array($row['Jenis Kelamin (L/P)'], ['Laki-laki', 'Perempuan', 'L', 'P'], true)) {
                $errors[] = "Baris {$line}: jenis kelamin {$row['Jenis Kelamin (L/P)']} tidak dikenal.";
            }

            $rows[] = $row;
        }
        fclose($handle);

        foreach ($nisnLines as $nisn => $lines) {
            if (count($lines) > 1) {
                $errors[] = "NISN {$nisn} ganda pada baris ".implode(', ', $lines).'.';
            }
        }
        foreach ($nomorIndukLines as $nomorInduk => $lines) {
            if (count($lines) > 1) {
                $errors[] = "Nomor Induk {$nomorInduk} ganda pada baris ".implode(', ', $lines).'.';
            }
        }

        if (count($rows) === 0) {
            $errors[] = 'File CSV biodata tidak memiliki baris data siswa.';
        }
        if ($expectedRows > 0 && count($rows) !== $expectedRows) {
            $errors[] = 'Jumlah siswa harus '.$expectedRows.', ditemukan '.count($rows).'.';
        }

        if (! $errors) {
            $nisns = array_values(array_unique(array_column($rows, 'NISN')));
            $nomorInduks = array_values(array_unique(array_column($rows, 'Nomor Induk')));
            $existing = Student::query()
                ->where('tka_year', $tkaYear)
                ->where(function ($query) use ($nisns, $nomorInduks): void {
                    $query->whereIn('nisn', $nisns)->orWhereIn('nomor_induk', $nomorInduks);
                })
                ->get(['id', 'nisn', 'nomor_induk']);
            $byNomorInduk = $existing->whereNotNull('nomor_induk')->keyBy('nomor_induk');
            foreach ($rows as $row) {
                $owner = $byNomorInduk->get($row['Nomor Induk']);
                if ($owner && $owner->nisn !== $row['NISN']) {
                    $errors[] = "Baris {$row['__line']}: Nomor Induk {$row['Nomor Induk']} sudah dipakai NISN {$owner->nisn} pada TKA {$tkaYear}.";
                }
            }
        }

        if ($errors) {
            throw new StudentBiodataImportException($errors);
        }

        $batchId = DB::table('import_batches')->insertGetId([
            'source_file' => 'biodata:'.basename($sourceName ?: $path),
            'rows_read' => count($rows),
            'rows_succeeded' => 0,
            'rows_failed' => 0,
            'operator' => $operator,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $created = 0;
            $updated = 0;
            DB::transaction(function () use ($rows, $tkaYear, $batchId, &$created, &$updated): void {
                $existing = Student::where('tka_year', $tkaYear)
                    ->whereIn('nisn', array_column($rows, 'NISN'))
                    ->get()
                    ->keyBy('nisn');

                foreach ($rows as $row) {
                    $birthDate = \DateTimeImmutable::createFromFormat('!d-m-Y', $row['Tanggal Lahir (DD-MM-YYYY)'])->format('Y-m-d');
                    $gender = match ($row['Jenis Kelamin (L/P)']) {
                        'L', 'Laki-laki' => 'Laki-laki',
                        'P', 'Perempuan' => 'Perempuan',
                    };
                    $payload = [
                        'name' => $row['Nama Peserta'],
                        'birth_place' => $row['Tempat Lahir'],
                        'birth_date' => $birthDate,
                        'gender' => $gender,
                        'program_studi' => $row['Program Studi/Keahlian'],
                        'parent_name' => $row['Nama Orang Tua'],
                        'nomor_induk' => $row['Nomor Induk'],
                        'keikutsertaan' => $row['Keikutsertaan'],
                        'pilihan_1_mapel' => $row['Mata Pelajaran Pilihan 1'],
                        'pilihan_2_mapel' => $row['Mata Pelajaran Pilihan 2'],
                        'biodata_updated_at' => $row['Last Update'],
                    ];
                    $student = $existing->get($row['NISN']);
                    if ($student) {
                        $student->update($payload);
                        $updated++;
                    } else {
                        Student::create(['tka_year' => $tkaYear, 'nisn' => $row['NISN']] + $payload);
                        $created++;
                    }
                }
                DB::table('import_batches')->where('id', $batchId)->update([
                    'rows_succeeded' => count($rows),
                    'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            DB::table('import_batches')->where('id', $batchId)->update([
                'rows_failed' => count($rows),
                'updated_at' => now(),
            ]);
            throw new StudentBiodataImportException(['Impor biodata dibatalkan karena data tidak dapat disimpan. Periksa kemungkinan NISN atau Nomor Induk sudah dipakai pada tahun yang sama.']);
        }

        return [
            'rows' => count($rows),
            'created' => $created,
            'updated' => $updated,
            'year' => $tkaYear,
            'batch_id' => $batchId,
        ];
    }

    public function templateCsv(): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, self::HEADERS, ',', '"', '');
        fputcsv($handle, [
            '', '0000000000', 'CONTOH - Nama Siswa', 'Ya', 'Ekonomi', 'Sejarah',
            'Desain Komunikasi Visual', 'Laki-laki', 'Kota Contoh', '01-01-2008',
            'Nama Orang Tua Contoh', 'CONTOH-001', '2026-01-01 00:00:00',
        ], ',', '"', '');
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return "\xEF\xBB\xBF".$csv;
    }
}
