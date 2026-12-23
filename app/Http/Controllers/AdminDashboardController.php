<?php

namespace App\Http\Controllers;

use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function show(Student $student): View
    {
        $student->load(['scores.subject']);

        return view('admin.students.show', compact('student'));
    }

    public function index(Request $request): View
    {
        $query = Student::query()->withCount('scores')->orderBy('name');
        $term = trim((string) $request->query('q', ''));
        if ($term !== '') {
            $query->where(fn ($builder) => $builder->where('name', 'like', '%'.$term.'%')
                ->orWhere('nisn', 'like', '%'.$term.'%')
                ->orWhere('participant_number', 'like', '%'.$term.'%'));
        }

        return view('admin.dashboard', ['students' => $query->paginate(25)->withQueryString(), 'term' => $term]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['source_pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480']]);
        $path = $request->file('source_pdf')->store('admin/source-pdfs', 'local');
        $request->session()->flash('uploaded_pdf', basename($path));
        $request->session()->flash('upload_notice', 'PDF tersimpan di storage privat untuk staging. File belum diparsing dan tidak mengubah data siswa. Periksa hasil ekstraksi dan rekonsiliasi sebelum impor.');

        return redirect()->route('admin.dashboard', $request->only('q', 'page'));
    }

    public function export(Request $request)
    {
        [$query, $redirect] = $this->buildExportQuery($request);
        if ($redirect) {
            return $redirect;
        }

        $filename = 'rekap-tka-'.config('school.tka_year').'-'.now()->format('Ymd-His').'.csv';
        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['NISN', 'Nomor Peserta', 'Nama', 'Tempat Lahir', 'Tanggal Lahir', 'Mata Uji', 'Jenis', 'Nilai', 'Predikat Sumber', 'Flag Istimewa']);
            foreach ($query->with(['scores.subject'])->get() as $student) {
                if ($student->scores->isEmpty()) {
                    fputcsv($output, array_map(fn ($value) => $this->csvSafe($value), [$student->nisn, $student->participant_number, $student->name, $student->birth_place, $student->birth_date?->format('Y-m-d'), '', '', '', '', '']));
                }
                foreach ($student->scores->sortBy('source_order') as $score) {
                    fputcsv($output, array_map(fn ($value) => $this->csvSafe($value), [$student->nisn, $student->participant_number, $student->name, $student->birth_place, $student->birth_date?->format('Y-m-d'), $score->subject->name, $score->is_required ? 'Wajib' : 'Pilihan', $score->score, $score->source_category, $score->isIstimewa() ? 'Ya' : 'Tidak']));
                }
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function exportPdf(Request $request)
    {
        [$query, $redirect] = $this->buildExportQuery($request);
        if ($redirect) {
            return $redirect;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }
        @ini_set('memory_limit', '512M');

        $students = $query->with(['scores.subject'])->get();
        $scope = $this->exportScope($request);
        $pdf = Pdf::loadView('admin.pdf.students', compact('students', 'scope'))->setPaper('a4', 'portrait');

        return $pdf->download('laporan-tka-'.config('school.tka_year').'-'.now()->format('Ymd-His').'.pdf')
            ->header('Cache-Control', 'private, no-store');
    }

    private function buildExportQuery(Request $request): array
    {
        $validated = $request->validate([
            'ids' => ['sometimes', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:students,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'all' => ['sometimes', 'boolean'],
        ]);
        $query = Student::query()->orderBy('students.name')->orderBy('students.id');

        if (! empty($validated['ids'])) {
            $query->whereIn('id', $validated['ids']);
        } elseif (($validated['q'] ?? '') !== '') {
            $term = trim($validated['q']);
            $query->where(fn ($builder) => $builder->where('name', 'like', '%'.$term.'%')->orWhere('nisn', 'like', '%'.$term.'%')->orWhere('participant_number', 'like', '%'.$term.'%'));
        } elseif (! ($validated['all'] ?? false)) {
            return [null, redirect()->route('admin.dashboard', $request->only('q'))
                ->withErrors(['export' => 'Pilih minimal satu siswa terlebih dahulu.'])];
        }

        return [$query, null];
    }

    private function exportScope(Request $request): string
    {
        if ($request->filled('ids')) {
            return 'Siswa terpilih ('.count((array) $request->input('ids')).' siswa)';
        }

        $term = trim((string) $request->query('q', ''));

        return $term !== '' ? 'Hasil pencarian: '.$term : 'Seluruh peserta';
    }

    private function csvSafe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[\s]*[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
