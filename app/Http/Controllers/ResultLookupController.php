<?php

namespace App\Http\Controllers;

use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ResultLookupController extends Controller
{
    public function lookup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nisn' => ['required', 'digits:10'],
            'tanggal_lahir' => ['required', 'date_format:Y-m-d'],
        ]);

        $student = Student::query()
            ->where('nisn', $validated['nisn'])
            ->whereDate('birth_date', $validated['tanggal_lahir'])
            ->orderByDesc('tka_year')
            ->orderByDesc('id')
            ->first();

        if (! $student) {
            return back()->withErrors(['lookup' => 'Data tidak ditemukan atau identitas tidak sesuai. Periksa kembali NISN dan tanggal lahir.'])->onlyInput();
        }

        $request->session()->regenerate();
        $request->session()->put('verified_student_id', $student->id);

        return redirect()->route('results.show');
    }

    public function show(Request $request): Response
    {
        $student = Student::with('scores.subject')->findOrFail($request->session()->get('verified_student_id'));

        return response()->view('results.show', ['student' => $student, 'tkaYear' => $student->tka_year])->header('Cache-Control', 'private, no-store');
    }

    public function downloadPdf(Request $request): Response
    {
        $student = Student::with('scores.subject')->findOrFail($request->session()->get('verified_student_id'));
        $pdf = Pdf::loadView('pdf.student-result', ['student' => $student, 'tkaYear' => $student->tka_year])->setPaper('a4', 'portrait');

        return $pdf->download('hasil-tka-'.$student->tka_year.'-'.Str::slug($student->name).'.pdf')
            ->header('Cache-Control', 'private, no-store');
    }

    public function leave(Request $request): RedirectResponse
    {
        $request->session()->forget('verified_student_id');
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
