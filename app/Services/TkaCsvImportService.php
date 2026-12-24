<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentScore;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;

class TkaCsvImportService
{
    public const HEADERS = [
        'no_urut', 'nomor_peserta_tka', 'nisn', 'nama_peserta', 'tempat_lahir', 'tanggal_lahir',
        'bahasa_indonesia', 'predikat_bahasa_indonesia', 'bahasa_inggris', 'predikat_bahasa_inggris',
        'matematika', 'predikat_matematika', 'pilihan_1_mapel', 'pilihan_1_nilai', 'predikat_pilihan_1',
        'pilihan_2_mapel', 'pilihan_2_nilai', 'predikat_pilihan_2', 'keterangan',
    ];

    private const REQUIRED_FIELDS = [
        'no_urut', 'nomor_peserta_tka', 'nisn', 'nama_peserta', 'tanggal_lahir',
        'bahasa_indonesia', 'predikat_bahasa_indonesia', 'bahasa_inggris', 'predikat_bahasa_inggris',
        'matematika', 'predikat_matematika', 'pilihan_1_mapel', 'pilihan_1_nilai', 'predikat_pilihan_1',
        'pilihan_2_mapel', 'pilihan_2_nilai', 'predikat_pilihan_2',
    ];

    public function import(string $path, int $tkaYear, int $expectedRows = 0, string $operator = 'admin', ?string $sourceName = null): array
    {
        if ($tkaYear < 2000 || $tkaYear > 2100) {
            throw new TkaCsvImportException(['TKA_YEAR tidak valid: '.$tkaYear]);
        }

        if (! is_file($path) || ! ($handle = @fopen($path, 'r'))) {
            throw new TkaCsvImportException(['File CSV tidak ditemukan atau tidak dapat dibaca.']);
        }

        $headers = fgetcsv($handle, null, ',', '"', '');
        if (isset($headers[0])) {
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        }
        if ($headers !== self::HEADERS) {
            fclose($handle);
            throw new TkaCsvImportException(['Header CSV tidak sesuai. Gunakan contoh format CSV yang tersedia.']);
        }

        $rows = [];
        $nisnLines = [];
        $participantLines = [];
        $errors = [];
        $line = 1;
        $expectedOrder = 1;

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
            if (trim((string) $row['no_urut']) !== '' && (int) $row['no_urut'] !== $expectedOrder) {
                $errors[] = "Baris {$line}: nomor urut tidak berurutan (seharusnya {$expectedOrder}).";
            }
            $expectedOrder++;

            if ($row['nisn'] !== '') {
                if (! preg_match('/^\d{10}$/', $row['nisn'])) {
                    $errors[] = "Baris {$line}: NISN {$row['nisn']} harus 10 digit.";
                }
                $nisnLines[$row['nisn']][] = $line;
            }
            if ($row['nomor_peserta_tka'] !== '') {
                $participantLines[$row['nomor_peserta_tka']][] = $line;
            }
            if ($row['tanggal_lahir'] !== '') {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $row['tanggal_lahir']);
                if (! $date || $date->format('Y-m-d') !== $row['tanggal_lahir']) {
                    $errors[] = "Baris {$line}: tanggal lahir {$row['tanggal_lahir']} tidak valid.";
                }
            }

            foreach ([
                ['bahasa_indonesia', 'predikat_bahasa_indonesia'],
                ['bahasa_inggris', 'predikat_bahasa_inggris'],
                ['matematika', 'predikat_matematika'],
                ['pilihan_1_nilai', 'predikat_pilihan_1'],
                ['pilihan_2_nilai', 'predikat_pilihan_2'],
            ] as [$scoreKey, $categoryKey]) {
                $score = $row[$scoreKey];
                $category = $row[$categoryKey];
                if ($score !== '' && $score !== '-' && (! is_numeric($score) || (float) $score < 0 || (float) $score > 9999.99)) {
                    $errors[] = "Baris {$line}: nilai {$scoreKey} '{$score}' tidak valid.";
                }
                if ($category !== '' && ! in_array($category, ['-', 'Istimewa', 'Baik', 'Memadai', 'Kurang'], true)) {
                    $errors[] = "Baris {$line}: predikat {$categoryKey} '{$category}' tidak dikenal.";
                }
                if ($score !== '' && $category !== '' && (($score === '-') !== ($category === '-'))) {
                    $errors[] = "Baris {$line}: nilai dan predikat kosong tidak konsisten pada {$scoreKey}.";
                }
            }

            $rows[] = $row;
        }
        fclose($handle);

        foreach ($nisnLines as $nisn => $lines) {
            if (count($lines) > 1) {
                $errors[] = "NISN {$nisn} ganda pada baris ".implode(', ', $lines).'.';
            }
        }
        foreach ($participantLines as $participant => $lines) {
            if (count($lines) > 1) {
                $errors[] = "Nomor peserta TKA {$participant} ganda pada baris ".implode(', ', $lines).'.';
            }
        }

        if (count($rows) === 0) {
            $errors[] = 'File CSV tidak memiliki baris data peserta.';
        }
        if ($expectedRows > 0 && count($rows) !== $expectedRows) {
            $errors[] = 'Jumlah peserta harus '.$expectedRows.', ditemukan '.count($rows).'.';
        }

        if (! $errors) {
            $nisns = array_values(array_unique(array_column($rows, 'nisn')));
            $participants = array_values(array_unique(array_filter(array_column($rows, 'nomor_peserta_tka'), fn ($value) => $value !== '')));
            $existing = Student::query()
                ->where('tka_year', $tkaYear)
                ->where(function ($query) use ($nisns, $participants): void {
                    $query->whereIn('nisn', $nisns);
                    if ($participants !== []) {
                        $query->orWhereIn('participant_number', $participants);
                    }
                })
                ->get(['id', 'nisn', 'participant_number']);
            $byNisn = $existing->keyBy('nisn');
            $byParticipant = $existing->whereNotNull('participant_number')->keyBy('participant_number');

            foreach ($rows as $row) {
                $existingNisn = $byNisn->get($row['nisn']);
                if ($existingNisn) {
                    $errors[] = "Baris {$row['__line']}: NISN {$row['nisn']} sudah terdaftar pada TKA {$tkaYear}.";
                }
                $existingParticipant = $byParticipant->get($row['nomor_peserta_tka']);
                if ($existingParticipant && $existingParticipant->nisn !== $row['nisn']) {
                    $errors[] = "Baris {$row['__line']}: nomor peserta TKA {$row['nomor_peserta_tka']} sudah dipakai NISN {$existingParticipant->nisn} pada TKA {$tkaYear}.";
                }
            }
        }

        if ($errors) {
            throw new TkaCsvImportException($errors);
        }

        $batchId = DB::table('import_batches')->insertGetId([
            'source_file' => basename($sourceName ?: $path),
            'rows_read' => count($rows),
            'rows_succeeded' => 0,
            'rows_failed' => 0,
            'operator' => $operator,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::transaction(function () use ($rows, $batchId, $tkaYear): void {
                foreach ($rows as $row) {
                    $student = Student::updateOrCreate(['nisn' => $row['nisn'], 'tka_year' => $tkaYear], [
                        'participant_number' => $row['nomor_peserta_tka'],
                        'name' => $row['nama_peserta'],
                        'birth_place' => $row['tempat_lahir'] ?: null,
                        'birth_date' => $row['tanggal_lahir'],
                    ]);
                    $student->scores()->delete();

                    $scores = [
                        [$row['bahasa_indonesia'], $row['predikat_bahasa_indonesia'], 'Bahasa Indonesia', true],
                        [$row['bahasa_inggris'], $row['predikat_bahasa_inggris'], 'Bahasa Inggris', true],
                        [$row['matematika'], $row['predikat_matematika'], 'Matematika', true],
                        [$row['pilihan_1_nilai'], $row['predikat_pilihan_1'], $row['pilihan_1_mapel'], false],
                        [$row['pilihan_2_nilai'], $row['predikat_pilihan_2'], $row['pilihan_2_mapel'], false],
                    ];
                    foreach ($scores as $index => [$score, $category, $subjectName, $required]) {
                        $subject = Subject::firstOrCreate(['name' => $subjectName], ['is_required' => $required]);
                        StudentScore::create([
                            'student_id' => $student->id,
                            'subject_id' => $subject->id,
                            'score' => $score === '-' ? null : $score,
                            'source_category' => $category === '-' ? null : $category,
                            'is_required' => $required,
                            'source_order' => $index + 1,
                        ]);
                    }
                }

                Student::where('nisn', '0000000001')
                    ->where('participant_number', 'DEMO-0001')
                    ->where('tka_year', $tkaYear)
                    ->delete();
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
            throw new TkaCsvImportException(['Impor dibatalkan karena data tidak dapat disimpan. Periksa kemungkinan NISN atau nomor peserta sudah dipakai pada tahun yang sama.']);
        }

        return [
            'rows' => count($rows),
            'scores' => count($rows) * 5,
            'year' => $tkaYear,
            'batch_id' => $batchId,
        ];
    }

    public function templateCsv(): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, self::HEADERS, ',', '"', '');
        fputcsv($handle, [
            '1', 'CONTOH-0001', '0000000000', 'CONTOH - Nama Siswa', 'Kota Contoh', '2008-01-01',
            '600.00', 'Memadai', '650.00', 'Baik', '575.00', 'Memadai',
            'Ekonomi', '625.00', 'Baik', 'Sejarah', '550.00', 'Memadai', '',
        ], ',', '"', '');
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return "\xEF\xBB\xBF".$csv;
    }
}
