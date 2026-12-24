<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Models\StudentScore;
use App\Models\Subject;
use Illuminate\Console\Command;

class SeedTkaDemo extends Command
{
    protected $signature = 'tka:demo-seed';
    protected $description = 'Tambahkan satu siswa dummy untuk mencoba alur hasil TKA';

    public function handle(): int
    {
        $tkaYear = (int) config('school.tka_year', 2026);
        if (Student::where('nisn', '0000000001')->where('tka_year', $tkaYear)->exists()) {
            $this->info('Data demo sudah tersedia untuk TKA '.$tkaYear.'. NISN: 0000000001, tanggal lahir: 2008-01-01.');
            return self::SUCCESS;
        }

        $student = Student::create(['tka_year' => $tkaYear, 'nisn' => '0000000001', 'participant_number' => 'DEMO-0001', 'name' => 'DEMO - Siswa Contoh', 'birth_place' => 'Kota Contoh', 'birth_date' => '2008-01-01']);
        $scores = [
            ['Bahasa Indonesia', 612.35, 'Memadai', true],
            ['Bahasa Inggris', 731.20, 'Baik', true],
            ['Matematika', 589.40, 'Memadai', true],
            ['Ekonomi', 650.20, 'Baik', false],
            ['Projek Kreatif dan Kewirausahaan', null, null, false],
        ];

        foreach ($scores as $index => [$name, $value, $category, $required]) {
            $subject = Subject::firstOrCreate(['name' => $name], ['is_required' => $required]);
            StudentScore::create(['student_id' => $student->id, 'subject_id' => $subject->id, 'score' => $value, 'source_category' => $category, 'is_required' => $required, 'source_order' => $index + 1]);
        }

        $this->info('Data dummy siap untuk TKA '.$tkaYear.'. NISN: 0000000001, tanggal lahir: 2008-01-01.');
        $this->warn('Data ini fiktif, berlabel DEMO, dan bukan hasil siswa dari PDF.');
        return self::SUCCESS;
    }
}
