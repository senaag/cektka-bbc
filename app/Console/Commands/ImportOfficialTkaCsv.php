<?php

namespace App\Console\Commands;

use App\Services\TkaCsvImportException;
use App\Services\TkaCsvImportService;
use Illuminate\Console\Command;

class ImportOfficialTkaCsv extends Command
{
    protected $signature = 'tka:import-official-csv {file=panduan/DKHTKA_2026_SMK_BUDI_BAKTI_CIWIDEY.csv : CSV DKHTKA terverifikasi} {--expected=458 : Jumlah peserta yang diharapkan; 0 untuk tidak membatasi}';
    protected $description = 'Validasi dan impor peserta dari CSV DKHTKA untuk tahun TKA aktif';

    public function handle(TkaCsvImportService $importer): int
    {
        $tkaYear = (int) config('school.tka_year', 2026);
        $expectedRows = (int) $this->option('expected');
        $path = $this->argument('file');

        try {
            $result = $importer->import($path, $tkaYear, $expectedRows, 'verified-csv-import', basename($path));
        } catch (TkaCsvImportException $exception) {
            foreach (array_slice($exception->errors, 0, 50) as $error) {
                $this->error($error);
            }
            if (count($exception->errors) > 50) {
                $this->error('Dan '.(count($exception->errors) - 50).' kesalahan lainnya.');
            }
            $this->error('Impor dibatalkan tanpa perubahan database ('.count($exception->errors).' kesalahan).');
            return self::FAILURE;
        }

        $this->info('Berhasil impor '.$result['rows'].' peserta ('.$result['scores'].' nilai) untuk TKA '.$result['year'].' dari CSV DKHTKA.');
        $this->line('Data tahun lain tidak diubah; nilai/predikat tanda - disimpan sebagai NULL; siswa demo tahun aktif dihapus.');
        return self::SUCCESS;
    }
}
