<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentScore;
use App\Models\Subject;
use App\Services\StudentBiodataImportService;
use App\Services\TkaCsvImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['school.admin_email' => 'admin@example.test', 'school.admin_password' => 'demo-secret', 'school.modify_data' => true]);
    }

    public function test_admin_login_and_dashboard_access_are_protected(): void
    {
        $this->get('/admin')->assertForbidden();
        $this->post('/admin/login', ['email' => 'admin@example.test', 'password' => 'demo-secret'])
            ->assertRedirect('/admin')->assertSessionHas('is_admin', true);
        $this->get('/admin')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Panel pengelolaan');
    }

    public function test_logged_in_admin_keeps_dashboard_access_from_public_pages_and_login_redirects(): void
    {
        $this->withoutVite()->get('/')
            ->assertOk()
            ->assertSee('Login admin')
            ->assertDontSee('Dashboard admin');

        $this->withSession(['is_admin' => true])->get('/admin/login')
            ->assertRedirect(route('admin.dashboard'));

        $this->withoutVite()->withSession(['is_admin' => true])->get('/')
            ->assertOk()
            ->assertSee('Dashboard admin')
            ->assertDontSee('Login admin');

        $this->withoutVite()->withSession(['is_admin' => true])->get('/rekapitulasi')
            ->assertOk()
            ->assertSee('Dashboard admin')
            ->assertDontSee('Login admin');

        $this->withSession(['is_admin' => true])->get('/admin')
            ->assertOk()
            ->assertSee('Logout admin');
    }

    public function test_admin_can_logout_and_empty_export_is_rejected_with_a_message(): void
    {
        $this->withSession(['is_admin' => true])->post('/admin/logout')
            ->assertRedirect(route('admin.login'))->assertSessionMissing('is_admin');

        $this->withSession(['is_admin' => true])->get('/admin/export')
            ->assertRedirect(route('admin.dashboard', ['tka_year' => (int) config('school.tka_year')]))->assertSessionHasErrors('export');
    }

    public function test_admin_can_filter_and_export_by_tka_year_without_mixing_years(): void
    {
        Student::create(['tka_year' => 2026, 'nisn' => '0011223360', 'name' => 'Old Year Student', 'birth_date' => '2008-01-02']);
        Student::create(['tka_year' => 2027, 'nisn' => '0011223361', 'name' => 'New Year Student', 'birth_date' => '2008-01-03']);
        config(['school.tka_year' => 2027]);

        $this->withSession(['is_admin' => true])->get('/admin')
            ->assertOk()
            ->assertSee('New Year Student')
            ->assertDontSee('Old Year Student')
            ->assertSee('TKA 2026');

        $this->withSession(['is_admin' => true])->get('/admin?tka_year=2026')
            ->assertOk()
            ->assertSee('Old Year Student')
            ->assertDontSee('New Year Student');

        $response = $this->withSession(['is_admin' => true])->get('/admin/export?all=1&tka_year=2026');
        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('no_urut,nomor_peserta_tka,nisn,nama_peserta', $content);
        $this->assertStringContainsString('Old Year Student', $content);
        $this->assertStringNotContainsString('New Year Student', $content);
    }

    public function test_admin_can_search_students_and_export_selected_csv(): void
    {
        $student = Student::create(['nisn' => '0011223344', 'name' => 'Demo Admin Student', 'birth_date' => '2008-01-02']);
        $this->withSession(['is_admin' => true])->get('/admin?q=Demo')->assertOk()->assertSee('Demo Admin Student')->assertSee('Ekspor PDF pencarian')->assertSee(route('admin.students.show', $student));
        $this->withSession(['is_admin' => true])->get(route('admin.students.show', $student))
            ->assertOk()->assertSee('Rincian mata uji')->assertSee('Tidak tersedia')
            ->assertSee(route('admin.export.pdf', ['ids' => [$student->id]]), false);
        $response = $this->withSession(['is_admin' => true])->get('/admin/export?ids[]='.$student->id);
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Demo Admin Student', $response->streamedContent());
    }

    public function test_csv_export_uses_import_format_and_can_be_reimported(): void
    {
        $student = Student::create([
            'tka_year' => 2026,
            'nisn' => '0011223370',
            'participant_number' => 'P-2026-1',
            'name' => 'Roundtrip Student',
            'birth_place' => 'Bandung',
            'birth_date' => '2008-01-02',
        ]);
        $scores = [
            ['Bahasa Indonesia', '800.00', 'Istimewa', true],
            ['Bahasa Inggris', '700.00', 'Baik', true],
            ['Matematika', '600.00', 'Memadai', true],
            ['Ekonomi', '650.00', 'Baik', false],
            ['Sejarah', '500.00', 'Memadai', false],
        ];
        foreach ($scores as $index => [$name, $score, $category, $required]) {
            $subject = Subject::create(['name' => $name, 'is_required' => $required]);
            StudentScore::create([
                'student_id' => $student->id,
                'subject_id' => $subject->id,
                'score' => $score,
                'source_category' => $category,
                'is_required' => $required,
                'source_order' => $index + 1,
            ]);
        }

        $response = $this->withSession(['is_admin' => true])->get('/admin/export?ids[]='.$student->id.'&tka_year=2026');
        $response->assertOk();
        $content = $response->streamedContent();
        $lines = preg_split('/\r\n|\n|\r/', trim(preg_replace('/^\xEF\xBB\xBF/', '', $content)));

        $this->assertSame(implode(',', TkaCsvImportService::HEADERS), $lines[0]);
        $this->assertCount(2, $lines);
        $this->assertSame([
            '1', 'P-2026-1', '0011223370', 'Roundtrip Student', 'Bandung', '2008-01-02',
            '800.00', 'Istimewa', '700.00', 'Baik', '600.00', 'Memadai',
            'Ekonomi', '650.00', 'Baik', 'Sejarah', '500.00', 'Memadai', '',
        ], str_getcsv($lines[1]));

        config(['school.tka_year' => 2027]);
        $path = tempnam(sys_get_temp_dir(), 'tka-roundtrip-');
        file_put_contents($path, $content);
        try {
            $result = app(TkaCsvImportService::class)->import($path, 2027, 1, 'test');
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $result['rows']);
        $this->assertDatabaseHas('students', ['nisn' => '0011223370', 'tka_year' => 2027, 'name' => 'Roundtrip Student']);
    }

    public function test_admin_can_export_formal_pdf_for_selected_students(): void
    {
        $student = Student::create(['nisn' => '0011223346', 'name' => 'Siswa Laporan PDF', 'birth_date' => '2008-01-02']);
        $subject = Subject::create(['name' => 'Bahasa Indonesia', 'is_required' => true]);
        StudentScore::create([
            'student_id' => $student->id,
            'subject_id' => $subject->id,
            'score' => '800.00',
            'source_category' => 'Istimewa',
            'is_required' => true,
            'source_order' => 1,
        ]);

        $response = $this->withSession(['is_admin' => true])->get('/admin/export/pdf?ids[]='.$student->id);

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_csv_export_neutralizes_spreadsheet_formulas(): void
    {
        $student = Student::create(['nisn' => '0011223345', 'name' => '=CMD()', 'birth_date' => '2008-01-02']);
        $response = $this->withSession(['is_admin' => true])->get('/admin/export?ids[]='.$student->id);
        $response->assertOk();
        $this->assertStringContainsString("'=CMD()", $response->streamedContent());
    }

    public function test_portfolio_pdf_view_is_table_free_and_breaks_only_between_students(): void
    {
        $students = collect([
            Student::create(['nisn' => '0011223347', 'name' => 'Siswa Pertama', 'birth_date' => '2008-01-02']),
            Student::create(['nisn' => '0011223348', 'name' => 'Siswa Kedua', 'birth_date' => '2008-01-03']),
        ]);

        $html = view('admin.pdf.students', ['students' => $students, 'scope' => 'Uji'])->render();

        $this->assertStringNotContainsString('<table', $html);
        $this->assertSame(1, substr_count($html, 'style="page-break-after: always;"'));
    }

    public function test_admin_can_download_csv_import_template(): void
    {
        $response = $this->withSession(['is_admin' => true])->get(route('admin.import.template'));

        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('no_urut,nomor_peserta_tka,nisn', $response->getContent());
        $this->assertStringContainsString('CONTOH - Nama Siswa', $response->getContent());
    }

    public function test_admin_can_import_csv_for_active_tka_year_without_removing_other_years(): void
    {
        config(['school.tka_year' => 2027]);
        Student::create(['tka_year' => 2026, 'nisn' => '0012345678', 'name' => 'Old Import Student', 'birth_date' => '2008-01-02']);
        $csv = implode(PHP_EOL, [
            'no_urut,nomor_peserta_tka,nisn,nama_peserta,tempat_lahir,tanggal_lahir,bahasa_indonesia,predikat_bahasa_indonesia,bahasa_inggris,predikat_bahasa_inggris,matematika,predikat_matematika,pilihan_1_mapel,pilihan_1_nilai,predikat_pilihan_1,pilihan_2_mapel,pilihan_2_nilai,predikat_pilihan_2,keterangan',
            '1,P-2027-1,0012345678,New Import Student,Bandung,2008-01-02,800.00,Istimewa,700.00,Baik,600.00,Memadai,Ekonomi,650.00,Baik,Sejarah,500.00,Memadai,',
        ]).PHP_EOL;
        $file = UploadedFile::fake()->createWithContent('data-tka-2027.csv', $csv);

        $this->withSession(['is_admin' => true])->post(route('admin.import.csv'), ['csv_file' => $file, 'tka_year' => 2027])
            ->assertRedirect(route('admin.dashboard', ['tka_year' => 2027]))
            ->assertSessionHas('import_result');

        $student = Student::where('nisn', '0012345678')->where('tka_year', 2027)->firstOrFail();
        $this->assertSame('New Import Student', $student->name);
        $this->assertSame(5, $student->scores()->count());
        $this->assertDatabaseHas('students', ['nisn' => '0012345678', 'tka_year' => 2026, 'name' => 'Old Import Student']);
    }

    public function test_admin_csv_import_aborts_whole_file_when_identity_is_duplicated(): void
    {
        $header = implode(',', TkaCsvImportService::HEADERS);
        $row = fn (int $no, string $participant, string $nisn, string $name): string => "{$no},{$participant},{$nisn},{$name},Bandung,2008-01-02,600.00,Memadai,650.00,Baik,575.00,Memadai,Ekonomi,625.00,Baik,Sejarah,550.00,Memadai,";
        $csv = implode(PHP_EOL, [
            $header,
            $row(1, 'P-2027-1', '0011223401', 'First Student'),
            $row(2, 'P-2027-2', '0011223401', 'Duplicate NISN'),
            $row(3, 'P-2027-1', '0011223402', 'Duplicate Participant'),
        ]).PHP_EOL;
        $file = UploadedFile::fake()->createWithContent('duplikat.csv', $csv);

        $response = $this->withSession(['is_admin' => true])->post(route('admin.import.csv'), ['csv_file' => $file]);
        $response->assertRedirect(route('admin.dashboard'))->assertSessionHas('import_errors');
        $errors = implode(' | ', session('import_errors'));

        $this->assertStringContainsString('NISN 0011223401 ganda pada baris 2, 3.', $errors);
        $this->assertStringContainsString('Nomor peserta TKA P-2027-1 ganda pada baris 2, 4.', $errors);
        $this->assertDatabaseCount('students', 0);
    }

    public function test_admin_csv_import_rejects_empty_identity_and_database_conflicts(): void
    {
        config(['school.tka_year' => 2027]);
        Student::create(['tka_year' => 2027, 'nisn' => '0011223411', 'participant_number' => 'P-2027-1', 'name' => 'Existing Student', 'birth_date' => '2008-01-02']);
        $header = implode(',', TkaCsvImportService::HEADERS);

        $emptyIdentity = implode(PHP_EOL, [
            $header,
            '1,,,Empty Identity,Bandung,2008-01-02,600.00,Memadai,650.00,Baik,575.00,Memadai,Ekonomi,625.00,Baik,Sejarah,550.00,Memadai,',
        ]).PHP_EOL;
        $this->withSession(['is_admin' => true])
            ->post(route('admin.import.csv'), ['csv_file' => UploadedFile::fake()->createWithContent('kosong.csv', $emptyIdentity)])
            ->assertSessionHas('import_errors');
        $emptyErrors = implode(' | ', session('import_errors'));
        $this->assertStringContainsString('kolom nomor_peserta_tka kosong.', $emptyErrors);
        $this->assertStringContainsString('kolom nisn kosong.', $emptyErrors);

        $conflict = implode(PHP_EOL, [
            $header,
            '1,P-2027-1,0011223412,Conflict Student,Bandung,2008-01-02,600.00,Memadai,650.00,Baik,575.00,Memadai,Ekonomi,625.00,Baik,Sejarah,550.00,Memadai,',
        ]).PHP_EOL;
        $this->withSession(['is_admin' => true])
            ->post(route('admin.import.csv'), ['csv_file' => UploadedFile::fake()->createWithContent('konflik.csv', $conflict)])
            ->assertSessionHas('import_errors');
        $conflictErrors = implode(' | ', session('import_errors'));
        $this->assertStringContainsString('nomor peserta TKA P-2027-1 sudah dipakai NISN 0011223411 pada TKA 2027.', $conflictErrors);
        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseMissing('students', ['nisn' => '0011223412']);
    }

    public function test_admin_can_delete_only_active_tka_year_with_password_confirmation(): void
    {
        config(['school.tka_year' => 2027]);
        $old = Student::create(['tka_year' => 2026, 'nisn' => '0011223501', 'name' => 'Old Year Kept', 'birth_date' => '2008-01-02']);
        $active = Student::create(['tka_year' => 2027, 'nisn' => '0011223502', 'name' => 'Active Year Deleted', 'birth_date' => '2008-01-02']);
        $subject = Subject::create(['name' => 'Matematika', 'is_required' => true]);
        StudentScore::create(['student_id' => $old->id, 'subject_id' => $subject->id, 'score' => '600.00', 'source_category' => 'Memadai', 'is_required' => true, 'source_order' => 1]);
        StudentScore::create(['student_id' => $active->id, 'subject_id' => $subject->id, 'score' => '700.00', 'source_category' => 'Baik', 'is_required' => true, 'source_order' => 1]);

        $this->withSession(['is_admin' => true])->get('/admin')->assertOk()
            ->assertSee('Zona berbahaya')
            ->assertSee('id="delete_password"', false);

        $this->withSession(['is_admin' => true])->delete(route('admin.data.delete'), ['password' => 'salah', 'tka_year' => 2026])
            ->assertRedirect(route('admin.dashboard', ['tka_year' => 2027]))
            ->assertSessionHasErrors('delete_data');
        $this->assertDatabaseHas('students', ['id' => $active->id]);

        $this->withSession(['is_admin' => true])->delete(route('admin.data.delete'), [])
            ->assertSessionHasErrors('password');

        $this->withSession(['is_admin' => true])->delete(route('admin.data.delete'), ['password' => 'demo-secret', 'tka_year' => 2026])
            ->assertRedirect(route('admin.dashboard', ['tka_year' => 2027]))
            ->assertSessionHas('delete_result');

        $this->assertDatabaseMissing('students', ['id' => $active->id]);
        $this->assertDatabaseMissing('student_scores', ['student_id' => $active->id]);
        $this->assertDatabaseHas('students', ['id' => $old->id]);
        $this->assertDatabaseHas('student_scores', ['student_id' => $old->id]);
    }

    public function test_csv_import_updates_existing_biodata_student_without_removing_biodata_fields(): void
    {
        config(['school.tka_year' => 2027]);
        $existing = Student::create([
            'tka_year' => 2027, 'nisn' => '0011223411', 'name' => 'Biodata Student', 'birth_date' => '2008-01-02',
            'gender' => 'Laki-laki', 'program_studi' => 'Bisnis Retail', 'parent_name' => 'Parent Name',
            'nomor_induk' => 'NI-2027-1', 'keikutsertaan' => 'Ya', 'pilihan_1_mapel' => 'Ekonomi', 'pilihan_2_mapel' => 'Sejarah',
        ]);
        $header = implode(',', TkaCsvImportService::HEADERS);
        $row = fn (int $no, string $participant, string $nisn, string $name): string => "{$no},{$participant},{$nisn},{$name},Bandung,2008-01-02,600.00,Memadai,650.00,Baik,575.00,Memadai,Ekonomi,625.00,Baik,Sejarah,550.00,Memadai,";
        $csv = implode(PHP_EOL, [
            $header,
            $row(1, 'P-2027-3', '0011223411', 'Score Imported Name'),
        ]).PHP_EOL;

        $this->withSession(['is_admin' => true])
            ->post(route('admin.import.csv'), ['csv_file' => UploadedFile::fake()->createWithContent('update-nilai.csv', $csv)])
            ->assertRedirect()
            ->assertSessionHas('import_result');

        $existing->refresh();
        $this->assertSame('Score Imported Name', $existing->name);
        $this->assertSame('P-2027-3', $existing->participant_number);
        $this->assertSame('Laki-laki', $existing->gender);
        $this->assertSame('Bisnis Retail', $existing->program_studi);
        $this->assertSame('Parent Name', $existing->parent_name);
        $this->assertSame('NI-2027-1', $existing->nomor_induk);
        $this->assertSame(5, $existing->scores()->count());
    }

    public function test_admin_pdf_export_is_limited_to_fifty_students(): void
    {
        for ($i = 1; $i <= 51; $i++) {
            Student::create(['tka_year' => 2026, 'nisn' => str_pad((string) $i, 10, '0', STR_PAD_LEFT), 'name' => 'Student '.$i, 'birth_date' => '2008-01-02']);
        }

        $json = $this->withSession(['is_admin' => true])->getJson('/admin/export/pdf?all=1&tka_year=2026');
        $json->assertStatus(422);
        $this->assertStringContainsString('dibatasi maksimal 50 siswa', $json->json('message'));
        $this->assertStringContainsString('51 siswa', $json->json('message'));

        $this->withSession(['is_admin' => true])->get('/admin/export/pdf?all=1&tka_year=2026')
            ->assertRedirect(route('admin.dashboard', ['tka_year' => 2026]))
            ->assertSessionHasErrors('export');
    }

    public function test_admin_can_import_biodata_csv_and_update_or_add_students(): void
    {
        config(['school.tka_year' => 2026]);
        $existing = Student::create(['tka_year' => 2026, 'nisn' => '0011223701', 'name' => 'Existing Biodata', 'birth_date' => '2008-01-02']);
        $subject = Subject::create(['name' => 'Matematika', 'is_required' => true]);
        StudentScore::create(['student_id' => $existing->id, 'subject_id' => $subject->id, 'score' => '700.00', 'source_category' => 'Baik', 'is_required' => true, 'source_order' => 1]);

        $csv = implode(PHP_EOL, [
            implode(',', StudentBiodataImportService::HEADERS),
            ',0011223701,Existing Biodata,Ya,Ekonomi,Sejarah,Desain Komunikasi Visual,Laki-laki,Bandung,02-01-2008,Orang Tua Lama,242510001,2026-09-25 19:26:44',
            ',0011223702,New Biodata Student,Ya,Fisika,Kimia,Rekayasa Perangkat Lunak,Perempuan,Bandung,03-01-2008,Orang Tua Baru,242510002,2026-09-25 19:26:45',
        ]).PHP_EOL;
        $file = UploadedFile::fake()->createWithContent('biodata.csv', $csv);

        $this->withSession(['is_admin' => true])->post(route('admin.import.biodata'), ['biodata_file' => $file, 'tka_year' => 2026])
            ->assertRedirect(route('admin.dashboard', ['tka_year' => 2026]))
            ->assertSessionHas('biodata_result');

        $existing->refresh();
        $this->assertSame('Laki-laki', $existing->gender);
        $this->assertSame('Desain Komunikasi Visual', $existing->program_studi);
        $this->assertSame('Orang Tua Lama', $existing->parent_name);
        $this->assertSame('242510001', $existing->nomor_induk);
        $this->assertSame(1, $existing->scores()->count());

        $created = Student::where('nisn', '0011223702')->where('tka_year', 2026)->firstOrFail();
        $this->assertSame('New Biodata Student', $created->name);
        $this->assertSame('Perempuan', $created->gender);
        $this->assertSame('Rekayasa Perangkat Lunak', $created->program_studi);
        $this->assertSame(0, $created->scores()->count());
    }

    public function test_admin_biodata_import_rejects_duplicate_nisn_and_rolls_back(): void
    {
        $csv = implode(PHP_EOL, [
            implode(',', StudentBiodataImportService::HEADERS),
            ',0011223703,First Biodata,Ya,Ekonomi,Sejarah,Desain Komunikasi Visual,Laki-laki,Bandung,02-01-2008,Orang Tua,242510003,2026-09-25 19:26:44',
            ',0011223703,Duplicate Biodata,Ya,Ekonomi,Sejarah,Bisnis Retail,Perempuan,Bandung,02-01-2008,Orang Tua,242510004,2026-09-25 19:26:44',
        ]).PHP_EOL;
        $file = UploadedFile::fake()->createWithContent('biodata-duplikat.csv', $csv);

        $this->withSession(['is_admin' => true])->post(route('admin.import.biodata'), ['biodata_file' => $file])
            ->assertSessionHas('biodata_errors');
        $errors = implode(' | ', session('biodata_errors'));
        $this->assertStringContainsString('NISN 0011223703 ganda pada baris 2, 3.', $errors);
        $this->assertDatabaseMissing('students', ['nisn' => '0011223703']);
    }

    public function test_admin_can_download_biodata_csv_template(): void
    {
        $response = $this->withSession(['is_admin' => true])->get(route('admin.import.biodata.template'));
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Cek,NISN,"Nama Peserta"', $response->getContent());
        $this->assertStringContainsString('CONTOH - Nama Siswa', $response->getContent());
    }

    public function test_admin_csv_import_reports_invalid_file_errors(): void
    {
        $file = UploadedFile::fake()->createWithContent('salah-format.csv', 'kolom,salah'.PHP_EOL);

        $this->withSession(['is_admin' => true])->post(route('admin.import.csv'), ['csv_file' => $file])
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('import_errors');

        $this->assertDatabaseCount('students', 0);
    }

    public function test_modify_data_false_hides_and_blocks_csv_import_and_deletion(): void
    {
        config(['school.modify_data' => false]);
        $student = Student::create(['nisn' => '0011223601', 'name' => 'Protected Student', 'birth_date' => '2008-01-02']);

        $this->withSession(['is_admin' => true])->get('/admin')->assertOk()
            ->assertSee('Ekspor CSV')
            ->assertDontSee('Impor CSV')
            ->assertDontSee('Zona berbahaya')
            ->assertDontSee('name="csv_file"', false)
            ->assertDontSee('id="delete_password"', false);

        $this->withSession(['is_admin' => true])->post(route('admin.import.csv'), [])->assertForbidden();
        $this->withSession(['is_admin' => true])->get(route('admin.import.template'))->assertForbidden();
        $this->withSession(['is_admin' => true])->post(route('admin.import.biodata'), [])->assertForbidden();
        $this->withSession(['is_admin' => true])->get(route('admin.import.biodata.template'))->assertForbidden();
        $this->withSession(['is_admin' => true])->delete(route('admin.data.delete'), ['password' => 'demo-secret'])->assertForbidden();
        $this->assertDatabaseHas('students', ['id' => $student->id]);
    }

    public function test_admin_export_controls_include_progress_overlay(): void
    {
        $this->withSession(['is_admin' => true])->get('/admin')
            ->assertOk()
            ->assertSee('id="export-overlay"', false)
            ->assertSee('data-export="csv"', false)
            ->assertSee('data-export="pdf"', false)
            ->assertSee('backdrop-blur-sm', false)
            ->assertSee('name="csv_file"', false)
            ->assertSee(route('admin.import.template'), false)
            ->assertSee('id="tka_year"', false)
            ->assertSee('yearFilter.form?.submit()', false)
            ->assertDontSee('Ekspor PDF semua')
            ->assertSee('Ekspor PDF tersedia lewat pencarian');
    }

    public function test_admin_pdf_upload_is_stored_on_private_disk_only(): void
    {
        Storage::fake('local');
        $response = $this->withSession(['is_admin' => true])->post('/admin/pdf', ['source_pdf' => UploadedFile::fake()->create('dkhtka.pdf', 100, 'application/pdf')]);
        $response->assertRedirect('/admin')->assertSessionHas('upload_notice');
        $this->assertCount(1, Storage::disk('local')->allFiles('admin/source-pdfs'));
        $this->assertSame([], Storage::disk('public')->allFiles('admin/source-pdfs'));
    }
}
