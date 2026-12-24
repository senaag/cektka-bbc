<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Models\StudentScore;
use App\Models\Subject;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportTkaCsv extends Command
{
    protected $signature = 'tka:import {file : CSV hasil ekstraksi yang sudah diverifikasi} {--expected=458 : Jumlah peserta yang diharapkan; 0 untuk tidak membatasi}';
    protected $description = 'Impor data TKA terverifikasi dari CSV staging untuk tahun TKA aktif';

    public function handle(): int
    {
        $tkaYear = (int) config('school.tka_year', 2026);
        $expectedRows = (int) $this->option('expected');
        $path = $this->argument('file');
        if (! is_file($path) || ! ($handle = fopen($path, 'r'))) {
            $this->error('File CSV tidak dapat dibaca.');
            return self::FAILURE;
        }
        $headers = fgetcsv($handle, null, ',', '"', '');
        $expected = ['participant_number', 'nisn', 'name', 'birth_place', 'birth_date', 'subject_1', 'score_1', 'category_1', 'subject_2', 'score_2', 'category_2', 'subject_3', 'score_3', 'category_3', 'subject_4', 'score_4', 'category_4', 'subject_5', 'score_5', 'category_5'];
        if ($headers !== $expected) {
            fclose($handle);
            $this->error('Header CSV tidak sesuai format staging yang diharapkan.');
            return self::FAILURE;
        }

        $rows = [];
        $failures = [];
        while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $row = array_combine($headers, $values);
            $data = ['nisn' => $row['nisn'], 'name' => $row['name'], 'birth_date' => $row['birth_date']];
            $validator = Validator::make($data, ['nisn' => ['required', 'digits:10'], 'name' => ['required', 'string', 'max:150'], 'birth_date' => ['required', 'date_format:Y-m-d']]);
            for ($slot = 1; $slot <= 5; $slot++) {
                if (! in_array($row["category_{$slot}"], ['', 'Istimewa', 'Baik', 'Memadai', 'Kurang'], true)) $validator->errors()->add("category_{$slot}", 'Kategori sumber tidak dikenal.');
                if ($row["score_{$slot}"] !== '' && (! is_numeric($row["score_{$slot}"]) || (float) $row["score_{$slot}"] < 0 || (float) $row["score_{$slot}"] > 9999.99)) $validator->errors()->add("score_{$slot}", 'Nilai tidak valid.');
                if ($row["subject_{$slot}"] === '') $validator->errors()->add("subject_{$slot}", 'Nama mata uji wajib ada.');
            }
            if ($validator->fails()) $failures[] = 'Baris '.(count($rows) + count($failures) + 2).': '.$validator->errors()->first(); else $rows[] = $row;
        }
        fclose($handle);

        $batch = DB::table('import_batches')->insertGetId(['source_file' => basename($path), 'rows_read' => count($rows) + count($failures), 'rows_succeeded' => 0, 'rows_failed' => count($failures), 'operator' => get_current_user(), 'created_at' => now(), 'updated_at' => now()]);
        if ($failures || ($expectedRows > 0 && count($rows) !== $expectedRows)) {
            foreach ($failures as $failure) $this->error($failure);
            $this->error('Impor dibatalkan: harus '.$expectedRows.' baris valid dan tanpa kesalahan. Batch audit #'.$batch.'.');
            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($rows, $batch, $tkaYear): void {
                foreach ($rows as $row) {
                    $student = Student::create(['tka_year' => $tkaYear, 'nisn' => $row['nisn'], 'participant_number' => $row['participant_number'] ?: null, 'name' => $row['name'], 'birth_place' => $row['birth_place'] ?: null, 'birth_date' => $row['birth_date']]);
                    for ($slot = 1; $slot <= 5; $slot++) {
                        $required = $slot <= 3;
                        $subject = Subject::firstOrCreate(['name' => $row["subject_{$slot}"]], ['is_required' => $required]);
                        StudentScore::create(['student_id' => $student->id, 'subject_id' => $subject->id, 'score' => $row["score_{$slot}"] === '' ? null : $row["score_{$slot}"], 'source_category' => $row["category_{$slot}"] ?: null, 'is_required' => $required, 'source_order' => $slot]);
                    }
                }
                DB::table('import_batches')->where('id', $batch)->update(['rows_succeeded' => count($rows), 'updated_at' => now()]);
            });
        } catch (\Throwable $exception) {
            $this->error('Transaksi dibatalkan: '.$exception->getMessage());
            return self::FAILURE;
        }
        $this->info('Berhasil mengimpor '.count($rows).' peserta ('.(count($rows) * 5).' record nilai) untuk TKA '.$tkaYear.'. Batch audit #'.$batch.'.');
        return self::SUCCESS;
    }
}
