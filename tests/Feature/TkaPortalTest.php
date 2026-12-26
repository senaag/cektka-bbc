<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentScore;
use App\Models\Subject;
use App\Services\TkaGradingPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TkaPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_results_require_a_verified_session_and_lookup_does_not_put_identity_in_url(): void
    {
        $this->withoutVite()->get('/hasil-saya')->assertForbidden();
        $student = Student::create(['nisn' => '0012345678', 'name' => 'Test Student', 'birth_date' => '2008-01-02']);
        $response = $this->post('/hasil/cari', ['nisn' => $student->nisn, 'tanggal_lahir' => '2008-01-02']);
        $response->assertRedirect('/hasil-saya')->assertSessionHas('verified_student_id', $student->id);
    }

    public function test_lookup_failure_is_generic_and_result_page_has_no_store_header(): void
    {
        $this->withoutVite()->from('/')->post('/hasil/cari', ['nisn' => '0099999999', 'tanggal_lahir' => '2008-01-02'])
            ->assertRedirect('/')->assertSessionHasErrors('lookup');

        $student = Student::create(['nisn' => '0012345678', 'name' => 'Test Student', 'birth_date' => '2008-01-02']);
        $subject = Subject::create(['name' => 'Bahasa Indonesia', 'is_required' => true]);
        StudentScore::create(['student_id' => $student->id, 'subject_id' => $subject->id, 'score' => '725.00', 'source_category' => 'Baik', 'is_required' => true, 'source_order' => 1]);

        $this->withSession(['verified_student_id' => $student->id])->get('/hasil-saya')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Istimewa');
    }

    public function test_predicate_badges_use_requested_colors(): void
    {
        $student = Student::create(['nisn' => '0011223380', 'name' => 'Color Student', 'birth_date' => '2008-01-02']);
        $subject = Subject::create(['name' => 'Matematika', 'is_required' => true]);
        foreach ([['Kurang', '400.00'], ['Memadai', '600.00'], ['Baik', '700.00'], ['Istimewa', '800.00']] as $index => [$category, $score]) {
            StudentScore::create([
                'student_id' => $student->id, 'subject_id' => $subject->id, 'score' => $score,
                'source_category' => $category, 'is_required' => true, 'source_order' => $index + 1,
            ]);
        }

        $this->withoutVite()->withSession(['verified_student_id' => $student->id])->get('/hasil-saya')->assertOk()
            ->assertSee('Konversi:')
            ->assertSee('50,00')
            ->assertSee('87,50')
            ->assertSee('100,00')
            ->assertSee('bg-red-100 text-red-800')
            ->assertSee('bg-yellow-100 text-yellow-800')
            ->assertSee('bg-emerald-100 text-emerald-800')
            ->assertSee('bg-purple-100 text-purple-800');
    }

    public function test_score_conversion_uses_200_to_800_scale_and_only_supported_levels(): void
    {
        $policy = app(TkaGradingPolicy::class);

        $this->assertSame(25.0, $policy->convert(200));
        $this->assertSame(62.5, $policy->convert(500));
        $this->assertSame(90.63, $policy->convert(725));
        $this->assertSame(100.0, $policy->convert(800));
        $this->assertSame(25.0, $policy->convert(100));
        $this->assertSame(100.0, $policy->convert(900));
        $this->assertNull($policy->convert(null));

        config(['school.level' => 'SD']);
        $this->assertFalse($policy->supportsConversion());
        $this->assertNull($policy->convert(500));
    }

    public function test_recap_is_public_and_pdf_route_is_protected(): void
    {
        $this->withoutVite()->get('/rekapitulasi')->assertOk()->assertSee('Rata-rata hitung aplikasi');
        $this->get('/hasil-saya/pdf')->assertForbidden();
    }

    public function test_recap_uses_competition_ranks_and_omits_students_without_istimewa(): void
    {
        $this->studentWithScores('Tied A', 2);
        $this->studentWithScores('Tied B', 2);
        $this->studentWithScores('Tied C', 2);
        $this->studentWithScores('One Special', 1);
        $this->studentWithScores('No Special', 0);

        $response = $this->withoutVite()->get('/rekapitulasi')->assertOk();
        $leaders = $response->viewData('leaders');
        $averages = $response->viewData('averages');

        $this->assertSame([1, 1, 1, 4], $leaders->pluck('rank')->all());
        $this->assertNotContains('No Special', $leaders->pluck('name')->all());
        $this->assertSame([1, 1, 1, 4, 5], $averages->pluck('rank')->all());
    }

    private int $nisnCounter = 0;

    public function test_special_leaderboard_lists_subjects_and_orders_equal_counts_by_special_average(): void
    {
        $alpha = Student::create(['nisn' => '0011223351', 'name' => 'Alpha Student', 'birth_date' => '2008-01-02']);
        $beta = Student::create(['nisn' => '0011223352', 'name' => 'Beta Student', 'birth_date' => '2008-01-02']);
        $subjects = [
            'Bahasa Indonesia' => Subject::create(['name' => 'Bahasa Indonesia', 'is_required' => true]),
            'Bahasa Inggris' => Subject::create(['name' => 'Bahasa Inggris', 'is_required' => true]),
            'Matematika' => Subject::create(['name' => 'Matematika', 'is_required' => true]),
            'Ekonomi' => Subject::create(['name' => 'Ekonomi', 'is_required' => false]),
        ];
        $add = function (Student $student, string $subject, string $score, int $order) use ($subjects): void {
            StudentScore::create([
                'student_id' => $student->id,
                'subject_id' => $subjects[$subject]->id,
                'score' => $score,
                'source_category' => 'Istimewa',
                'is_required' => $subjects[$subject]->is_required,
                'source_order' => $order,
            ]);
        };
        $add($alpha, 'Bahasa Indonesia', '800.00', 1);
        $add($alpha, 'Matematika', '760.00', 2);
        $add($beta, 'Bahasa Inggris', '850.00', 1);
        $add($beta, 'Ekonomi', '800.00', 2);

        $response = $this->withoutVite()->get('/rekapitulasi')->assertOk();
        $leaders = $response->viewData('leaders');

        $this->assertSame(['Beta Student', 'Alpha Student'], $leaders->pluck('name')->all());
        $this->assertSame(['Bahasa Inggris', 'Ekonomi'], $leaders[0]->specialScores->pluck('subject.name')->all());
        $this->assertSame(['Bahasa Indonesia', 'Matematika'], $leaders[1]->specialScores->pluck('subject.name')->all());
        $response->assertDontSee('Rata-rata nilai Istimewa')->assertSee('Bahasa Inggris')->assertSee('Matematika');
    }

    public function test_same_nisn_can_exist_in_multiple_years_and_lookup_uses_latest_year(): void
    {
        $old = Student::create(['tka_year' => 2026, 'nisn' => '0012349999', 'name' => 'Old Year Student', 'birth_date' => '2008-01-02']);
        $new = Student::create(['tka_year' => 2027, 'nisn' => '0012349999', 'name' => 'New Year Student', 'birth_date' => '2008-01-02']);
        config(['school.tka_year' => 2028]);

        $this->post('/hasil/cari', ['nisn' => '0012349999', 'tanggal_lahir' => '2008-01-02'])
            ->assertRedirect('/hasil-saya')
            ->assertSessionHas('verified_student_id', $new->id);
        $this->assertNotSame($old->id, $new->id);
        $this->withoutVite()->get('/hasil-saya')->assertOk()->assertSee('TKA 2027');

        config(['school.tka_year' => 2029]);
        $this->post('/hasil/cari', ['nisn' => '0012349999', 'tanggal_lahir' => '2008-01-02'])
            ->assertRedirect('/hasil-saya')
            ->assertSessionHas('verified_student_id', $new->id);
    }

    public function test_recap_can_filter_by_program_studi(): void
    {
        $rpl = Student::create(['tka_year' => 2026, 'nisn' => '0011223395', 'name' => 'RPL Student', 'birth_date' => '2008-01-02', 'program_studi' => 'Rekayasa Perangkat Lunak']);
        $retail = Student::create(['tka_year' => 2026, 'nisn' => '0011223396', 'name' => 'Bisnis Student', 'birth_date' => '2008-01-02', 'program_studi' => 'Bisnis Retail']);
        $subject = Subject::create(['name' => 'Matematika', 'is_required' => true]);
        StudentScore::create(['student_id' => $rpl->id, 'subject_id' => $subject->id, 'score' => '800.00', 'source_category' => 'Istimewa', 'is_required' => true, 'source_order' => 1]);
        StudentScore::create(['student_id' => $retail->id, 'subject_id' => $subject->id, 'score' => '500.00', 'source_category' => 'Memadai', 'is_required' => true, 'source_order' => 1]);
        config(['school.tka_year' => 2026]);

        $all = $this->withoutVite()->get('/rekapitulasi?tka_year=2026')->assertOk();
        $this->assertContains('RPL Student', $all->viewData('averages')->pluck('name')->all());
        $this->assertContains('Bisnis Student', $all->viewData('averages')->pluck('name')->all());

        $filtered = $this->withoutVite()->get('/rekapitulasi?tka_year=2026&program_studi=Rekayasa+Perangkat+Lunak')->assertOk();
        $filtered->assertSee('Filter program keahlian')
            ->assertSee('Menampilkan jurusan: Rekayasa Perangkat Lunak')
            ->assertSee('RPL Student')
            ->assertDontSee('Bisnis Student');
        $this->assertGreaterThanOrEqual(7, substr_count($filtered->getContent(), 'Jurusan: Rekayasa Perangkat Lunak'));
        $this->assertSame(['RPL Student'], $filtered->viewData('leaders')->pluck('name')->all());
        $this->assertSame(['RPL Student'], $filtered->viewData('averages')->pluck('name')->all());
        $this->assertSame(['RPL Student'], $filtered->viewData('topScores')['Matematika']->pluck('name')->all());
    }

    public function test_recap_can_filter_by_tka_year_and_isolates_data(): void
    {
        $old = Student::create(['tka_year' => 2026, 'nisn' => '0011223390', 'name' => 'Old Recap Student', 'birth_date' => '2008-01-02']);
        $new = Student::create(['tka_year' => 2027, 'nisn' => '0011223391', 'name' => 'New Recap Student', 'birth_date' => '2008-01-02']);
        $subject = Subject::create(['name' => 'Matematika', 'is_required' => true]);
        StudentScore::create(['student_id' => $old->id, 'subject_id' => $subject->id, 'score' => '800.00', 'source_category' => 'Istimewa', 'is_required' => true, 'source_order' => 1]);
        StudentScore::create(['student_id' => $new->id, 'subject_id' => $subject->id, 'score' => '500.00', 'source_category' => 'Memadai', 'is_required' => true, 'source_order' => 1]);
        config(['school.tka_year' => 2027]);

        $this->withoutVite()->get('/rekapitulasi')->assertOk()
            ->assertSee('New Recap Student')
            ->assertDontSee('Old Recap Student')
            ->assertSee('TKA 2026')
            ->assertSee('TKA 2027');

        $oldResponse = $this->withoutVite()->get('/rekapitulasi?tka_year=2026')->assertOk()
            ->assertSee('Old Recap Student')
            ->assertDontSee('New Recap Student');
        $this->assertSame(['Old Recap Student'], $oldResponse->viewData('topScores')['Matematika']->pluck('name')->all());
    }

    public function test_importer_writes_active_tka_year_without_removing_previous_year_data(): void
    {
        Student::create(['tka_year' => 2026, 'nisn' => '0012345678', 'name' => 'Old Year Student', 'birth_date' => '2008-01-02']);
        config(['school.tka_year' => 2027]);
        $path = tempnam(sys_get_temp_dir(), 'tka-csv-');
        file_put_contents($path, implode(PHP_EOL, [
            'no_urut,nomor_peserta_tka,nisn,nama_peserta,tempat_lahir,tanggal_lahir,bahasa_indonesia,predikat_bahasa_indonesia,bahasa_inggris,predikat_bahasa_inggris,matematika,predikat_matematika,pilihan_1_mapel,pilihan_1_nilai,predikat_pilihan_1,pilihan_2_mapel,pilihan_2_nilai,predikat_pilihan_2,keterangan',
            '1,P-2027-1,0012345678,New Year Student,Bandung,2008-01-02,800.00,Istimewa,700.00,Baik,600.00,Memadai,Ekonomi,650.00,Baik,Sejarah,500.00,Memadai,',
        ]).PHP_EOL);

        try {
            $this->artisan('tka:import-official-csv', ['file' => $path, '--expected' => 1])->assertSuccessful();
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseHas('students', ['nisn' => '0012345678', 'tka_year' => 2026, 'name' => 'Old Year Student']);
        $this->assertDatabaseHas('students', ['nisn' => '0012345678', 'tka_year' => 2027, 'name' => 'New Year Student']);
        $this->assertSame(2, Student::where('nisn', '0012345678')->count());
    }

    public function test_recap_shows_top_subject_averages_and_top_scores_for_required_subjects(): void
    {
        $studentA = Student::create(['nisn' => '0011223301', 'name' => 'Student A', 'birth_date' => '2008-01-02']);
        $studentB = Student::create(['nisn' => '0011223302', 'name' => 'Student B', 'birth_date' => '2008-01-02']);
        $subjects = collect(['Bahasa Indonesia', 'Bahasa Inggris', 'Matematika', 'Fisika', 'Kimia', 'Biologi'])
            ->mapWithKeys(fn ($name) => [$name => Subject::create(['name' => $name, 'is_required' => in_array($name, ['Bahasa Indonesia', 'Bahasa Inggris', 'Matematika'], true)])]);
        $slots = [$studentA->id => 0, $studentB->id => 0];
        $addScore = function (Student $student, string $subjectName, string $score) use ($subjects, &$slots): void {
            StudentScore::create([
                'student_id' => $student->id,
                'subject_id' => $subjects[$subjectName]->id,
                'score' => $score,
                'source_category' => (float) $score >= 725 ? 'Istimewa' : 'Memadai',
                'is_required' => $subjects[$subjectName]->is_required,
                'source_order' => ++$slots[$student->id],
            ]);
        };

        $addScore($studentA, 'Bahasa Indonesia', '800.00');
        $addScore($studentA, 'Bahasa Inggris', '600.00');
        $addScore($studentA, 'Matematika', '900.00');
        $addScore($studentA, 'Fisika', '850.00');
        $addScore($studentA, 'Biologi', '500.00');
        $addScore($studentB, 'Bahasa Indonesia', '700.00');
        $addScore($studentB, 'Bahasa Inggris', '800.00');
        $addScore($studentB, 'Matematika', '500.00');
        $addScore($studentB, 'Kimia', '830.00');

        $response = $this->withoutVite()->get('/rekapitulasi')->assertOk();
        $subjectAverages = $response->viewData('subjectAverages');
        $subjectLowestAverages = $response->viewData('subjectLowestAverages');
        $topScores = $response->viewData('topScores');

        $this->assertSame(
            ['Fisika', 'Kimia', 'Bahasa Indonesia', 'Bahasa Inggris', 'Matematika'],
            $subjectAverages->pluck('name')->all()
        );
        $this->assertSame(
            ['Biologi', 'Bahasa Inggris', 'Matematika', 'Bahasa Indonesia', 'Kimia'],
            $subjectLowestAverages->pluck('name')->all()
        );
        $this->assertTrue($subjectLowestAverages->pluck('rank')->every(fn ($rank) => $rank >= 1));
        $response->assertSee('5 Mata Pelajaran dengan Rata-rata Terendah');
        $this->assertSame(['Student A', 'Student B'], $topScores['Bahasa Indonesia']->pluck('name')->all());
        $this->assertSame(['Student B', 'Student A'], $topScores['Bahasa Inggris']->pluck('name')->all());
        $this->assertSame(['Student A', 'Student B'], $topScores['Matematika']->pluck('name')->all());
        $this->assertStringNotContainsString('0011223301', $response->getContent());
    }

    private function studentWithScores(string $name, int $specialCount): Student
    {
        $student = Student::create([
            'nisn' => str_pad((string) (++$this->nisnCounter), 10, '0', STR_PAD_LEFT),
            'name' => $name,
            'birth_date' => '2008-01-02',
        ]);
        $subject = Subject::firstOrCreate(['name' => 'Matematika'], ['is_required' => true]);

        for ($slot = 1; $slot <= 5; $slot++) {
            StudentScore::create([
                'student_id' => $student->id,
                'subject_id' => $subject->id,
                'score' => $slot <= $specialCount ? '800.00' : '500.00',
                'source_category' => $slot <= $specialCount ? 'Istimewa' : 'Memadai',
                'is_required' => $slot <= 3,
                'source_order' => $slot,
            ]);
        }

        return $student;
    }
}
