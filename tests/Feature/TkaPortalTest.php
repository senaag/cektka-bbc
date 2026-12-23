<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentScore;
use App\Models\Subject;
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

    public function test_recap_is_public_and_pdf_route_is_protected(): void
    {
        $this->withoutVite()->get('/rekapitulasi')->assertOk()->assertSee('Rata-rata hitung aplikasi');
        $this->get('/hasil-saya/pdf')->assertForbidden();
    }
}
