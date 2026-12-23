<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentScore;
use App\Models\Subject;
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
        config(['school.admin_email' => 'admin@example.test', 'school.admin_password' => 'demo-secret']);
    }

    public function test_admin_login_and_dashboard_access_are_protected(): void
    {
        $this->get('/admin')->assertForbidden();
        $this->post('/admin/login', ['email' => 'admin@example.test', 'password' => 'demo-secret'])
            ->assertRedirect('/admin')->assertSessionHas('is_admin', true);
        $this->get('/admin')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Panel pengelolaan');
    }

    public function test_admin_can_logout_and_empty_export_is_rejected_with_a_message(): void
    {
        $this->withSession(['is_admin' => true])->post('/admin/logout')
            ->assertRedirect(route('admin.login'))->assertSessionMissing('is_admin');

        $this->withSession(['is_admin' => true])->get('/admin/export')
            ->assertRedirect('/admin')->assertSessionHasErrors('export');
    }

    public function test_admin_can_search_students_and_export_selected_csv(): void
    {
        $student = Student::create(['nisn' => '0011223344', 'name' => 'Demo Admin Student', 'birth_date' => '2008-01-02']);
        $this->withSession(['is_admin' => true])->get('/admin?q=Demo')->assertOk()->assertSee('Demo Admin Student')->assertSee(route('admin.students.show', $student));
        $this->withSession(['is_admin' => true])->get(route('admin.students.show', $student))
            ->assertOk()->assertSee('Rincian mata uji')->assertSee('Tidak tersedia')
            ->assertSee(route('admin.export.pdf', ['ids' => [$student->id]]), false);
        $response = $this->withSession(['is_admin' => true])->get('/admin/export?ids[]='.$student->id);
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Demo Admin Student', $response->streamedContent());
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

    public function test_admin_export_controls_include_progress_overlay(): void
    {
        $this->withSession(['is_admin' => true])->get('/admin')
            ->assertOk()
            ->assertSee('id="export-overlay"', false)
            ->assertSee('data-export="csv"', false)
            ->assertSee('data-export="pdf"', false)
            ->assertSee('backdrop-blur-sm', false);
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
