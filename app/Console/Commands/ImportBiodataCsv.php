<?php

namespace App\Console\Commands;

use App\Services\StudentBiodataImportException;
use App\Services\StudentBiodataImportService;
use Illuminate\Console\Command;

class ImportBiodataCsv extends Command
{
    protected $signature = 'tka:import-biodata {file=panduan/Download_Biodata2026.csv : CSV biodata siswa} {--expected=458 : Jumlah siswa yang diharapkan; 0 untuk tidak membatasi}';
    protected $description = 'Impor atau perbarui biodata siswa dari CSV untuk tahun TKA aktif';

    public function handle(StudentBiodataImportService $importer): int
    {
        $tkaYear = (int) config('school.tka_year', 2026);
        $expectedRows = (int) $this->option('expected');
        $path = $this->argument('file');

        try {
            $result = $importer->import($path, $tkaYear, $expectedRows, 'biodata-import', basename($path));
        } catch (StudentBiodataImportException $exception) {
            foreach (array_slice($exception->errors, 0, 50) as $error) {
                $this->error($error);
            }
            if (count($exception->errors) > 50) {
                $this->error('Dan '.(count($exception->errors) - 50).' kesalahan lainnya.');
            }
            $this->error('Impor biodata dibatalkan tanpa perubahan database ('.count($exception->errors).' kesalahan).');
            return self::FAILURE;
        }

        $this->info('Berhasil impor biodata '.$result['rows'].' siswa untuk TKA '.$result['year'].': '.$result['created'].' baru, '.$result['updated'].' diperbarui.');
        return self::SUCCESS;
    }
}
