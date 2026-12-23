<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Models\StudentScore;
use App\Models\Subject;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportOfficialTkaCsv extends Command
{
    protected $signature = 'tka:import-official-csv {file=panduan/DKHTKA_2026_SMK_BUDI_BAKTI_CIWIDEY.csv : CSV DKHTKA terverifikasi}';
    protected $description = 'Validasi dan impor 458 peserta dari CSV DKHTKA sekolah';

    private const HEADERS = [
        'no_urut', 'nomor_peserta_tka', 'nisn', 'nama_peserta', 'tempat_lahir', 'tanggal_lahir',
        'bahasa_indonesia', 'predikat_bahasa_indonesia', 'bahasa_inggris', 'predikat_bahasa_inggris',
        'matematika', 'predikat_matematika', 'pilihan_1_mapel', 'pilihan_1_nilai', 'predikat_pilihan_1',
        'pilihan_2_mapel', 'pilihan_2_nilai', 'predikat_pilihan_2', 'keterangan',
    ];

    public function handle(): int
    {
        $path = $this->argument('file');
        if (! is_file($path) || ! ($handle = fopen($path, 'r'))) {
            $this->error('File CSV tidak ditemukan atau tidak dapat dibaca: '.$path);
            return self::FAILURE;
        }

        $headers = fgetcsv($handle);
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        if ($headers !== self::HEADERS) {
            fclose($handle);
            $this->error('Header CSV tidak sama dengan format DKHTKA yang diharapkan.');
            return self::FAILURE;
        }

        $rows = [];
        $seenNisn = [];
        $seenParticipant = [];
        $errors = [];
        $line = 1;
        $expectedOrder = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            if (count($values) !== count(self::HEADERS)) {
                $errors[] = "Baris {$line}: jumlah kolom tidak sesuai.";
                continue;
            }
            $row = array_combine(self::HEADERS, $values);
            if ((int) $row['no_urut'] !== $expectedOrder) $errors[] = "Baris {$line}: nomor urut tidak berurutan.";
            $expectedOrder++;
            if (! preg_match('/^\d{10}$/', $row['nisn'])) $errors[] = "Baris {$line}: NISN harus 10 digit.";
            if (isset($seenNisn[$row['nisn']])) $errors[] = "Baris {$line}: NISN duplikat.";
            if (isset($seenParticipant[$row['nomor_peserta_tka']])) $errors[] = "Baris {$line}: nomor peserta duplikat.";
            $seenNisn[$row['nisn']] = true;
            $seenParticipant[$row['nomor_peserta_tka']] = true;
            if ($row['nama_peserta'] === '' || $row['nomor_peserta_tka'] === '') $errors[] = "Baris {$line}: identitas wajib kosong.";
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $row['tanggal_lahir']);
            if (! $date || $date->format('Y-m-d') !== $row['tanggal_lahir']) $errors[] = "Baris {$line}: tanggal lahir tidak valid.";

            foreach ([
                ['bahasa_indonesia', 'predikat_bahasa_indonesia'],
                ['bahasa_inggris', 'predikat_bahasa_inggris'],
                ['matematika', 'predikat_matematika'],
                ['pilihan_1_nilai', 'predikat_pilihan_1'],
                ['pilihan_2_nilai', 'predikat_pilihan_2'],
            ] as [$scoreKey, $categoryKey]) {
                $score = $row[$scoreKey];
                $category = $row[$categoryKey];
                if ($score !== '-' && (! is_numeric($score) || (float) $score < 0 || (float) $score > 9999.99)) $errors[] = "Baris {$line}: nilai {$scoreKey} tidak valid.";
                if (! in_array($category, ['-', 'Istimewa', 'Baik', 'Memadai', 'Kurang'], true)) $errors[] = "Baris {$line}: predikat {$categoryKey} tidak dikenal.";
                if (($score === '-') !== ($category === '-')) $errors[] = "Baris {$line}: nilai dan predikat kosong tidak konsisten pada {$scoreKey}.";
            }
            foreach (['pilihan_1_mapel', 'pilihan_2_mapel'] as $subjectKey) if ($row[$subjectKey] === '') $errors[] = "Baris {$line}: nama mata uji kosong.";
            $rows[] = $row;
        }
        fclose($handle);

        if (count($rows) !== 458) $errors[] = 'Jumlah peserta harus 458, ditemukan '.count($rows).'.';
        if ($errors) {
            foreach (array_slice($errors, 0, 30) as $error) $this->error($error);
            if (count($errors) > 30) $this->error('Dan '.(count($errors) - 30).' kesalahan lainnya.');
            $this->error('Impor dibatalkan tanpa perubahan database ('.count($errors).' kesalahan).');
            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($rows, $path): void {
                $batchId = DB::table('import_batches')->insertGetId([
                    'source_file' => basename($path), 'rows_read' => count($rows), 'rows_succeeded' => 0,
                    'rows_failed' => 0, 'operator' => 'verified-csv-import', 'created_at' => now(), 'updated_at' => now(),
                ]);

                foreach ($rows as $row) {
                    $student = Student::updateOrCreate(['nisn' => $row['nisn']], [
                        'participant_number' => $row['nomor_peserta_tka'], 'name' => $row['nama_peserta'],
                        'birth_place' => $row['tempat_lahir'] ?: null, 'birth_date' => $row['tanggal_lahir'],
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
                            'student_id' => $student->id, 'subject_id' => $subject->id,
                            'score' => $score === '-' ? null : $score,
                            'source_category' => $category === '-' ? null : $category,
                            'is_required' => $required, 'source_order' => $index + 1,
                        ]);
                    }
                }

                Student::where('nisn', '0000000001')->where('participant_number', 'DEMO-0001')->delete();
                DB::table('import_batches')->where('id', $batchId)->update(['rows_succeeded' => count($rows), 'updated_at' => now()]);
            });
        } catch (\Throwable $exception) {
            $this->error('Transaksi dibatalkan: '.$exception->getMessage());
            return self::FAILURE;
        }

        $this->info('Berhasil impor 458 peserta dan 2.290 nilai dari CSV DKHTKA.');
        $this->line('Nilai/predikat tanda - disimpan sebagai NULL; siswa demo lokal dihapus.');
        return self::SUCCESS;
    }
}
