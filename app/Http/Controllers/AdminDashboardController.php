<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\StudentScore;
use App\Services\StudentBiodataImportException;
use App\Services\StudentBiodataImportService;
use App\Services\TkaCsvImportException;
use App\Services\TkaCsvImportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    private const PDF_EXPORT_LIMIT = 50;

    public function show(Student $student): View
    {
        $student->load(['scores.subject']);

        return view('admin.students.show', ['student' => $student, 'tkaYear' => $student->tka_year]);
    }

    public function index(Request $request): View
    {
        $years = $this->availableYears();
        $year = $this->resolveYear($request->query('tka_year'), $years);
        $query = Student::query()->where('tka_year', $year)->withCount('scores')->orderBy('name');
        $term = trim((string) $request->query('q', ''));
        if ($term !== '') {
            $query->where(fn ($builder) => $builder->where('name', 'like', '%'.$term.'%')
                ->orWhere('nisn', 'like', '%'.$term.'%')
                ->orWhere('participant_number', 'like', '%'.$term.'%')
                ->orWhere('nomor_induk', 'like', '%'.$term.'%'));
        }

        return view('admin.dashboard', [
            'students' => $query->paginate(25)->withQueryString(),
            'term' => $term,
            'year' => $year,
            'years' => $years,
            'tkaYear' => $year,
            'activeYearCount' => Student::where('tka_year', (int) config('school.tka_year', 2026))->count(),
            'pdfExportLimit' => self::PDF_EXPORT_LIMIT,
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['source_pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480']]);
        $path = $request->file('source_pdf')->store('admin/source-pdfs', 'local');
        $request->session()->flash('uploaded_pdf', basename($path));
        $request->session()->flash('upload_notice', 'PDF tersimpan di storage privat untuk staging. File belum diparsing dan tidak mengubah data siswa. Periksa hasil ekstraksi dan rekonsiliasi sebelum impor.');

        return redirect()->route('admin.dashboard', $request->only('q', 'page', 'tka_year'));
    }

    public function importCsv(Request $request, TkaCsvImportService $importer): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);
        $tkaYear = (int) config('school.tka_year', 2026);
        $file = $request->file('csv_file');

        try {
            $result = $importer->import($file->getRealPath(), $tkaYear, 0, 'admin:'.(config('school.admin_email') ?: 'admin'), $file->getClientOriginalName());
            $request->session()->flash('import_result', $result);
        } catch (TkaCsvImportException $exception) {
            $request->session()->flash('import_errors', array_slice($exception->errors, 0, 50));
            $request->session()->flash('import_error_count', count($exception->errors));
        }

        return redirect()->route('admin.dashboard', $request->only('q', 'page', 'tka_year'));
    }

    public function downloadCsvTemplate(TkaCsvImportService $importer): \Illuminate\Http\Response
    {
        return response($importer->templateCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="contoh-format-import-tka.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function importBiodata(Request $request, StudentBiodataImportService $importer): RedirectResponse
    {
        $request->validate([
            'biodata_file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);
        $tkaYear = (int) config('school.tka_year', 2026);
        $file = $request->file('biodata_file');

        try {
            $result = $importer->import($file->getRealPath(), $tkaYear, 0, 'admin:'.(config('school.admin_email') ?: 'admin'), $file->getClientOriginalName());
            $request->session()->flash('biodata_result', $result);
        } catch (StudentBiodataImportException $exception) {
            $request->session()->flash('biodata_errors', array_slice($exception->errors, 0, 50));
            $request->session()->flash('biodata_error_count', count($exception->errors));
        }

        return redirect()->route('admin.dashboard', $request->only('q', 'page', 'tka_year'));
    }

    public function downloadBiodataTemplate(StudentBiodataImportService $importer): \Illuminate\Http\Response
    {
        return response($importer->templateCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="contoh-format-import-biodata.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function deleteActiveYearData(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Kata sandi admin wajib diisi untuk menghapus data.',
        ]);

        $tkaYear = (int) config('school.tka_year', 2026);
        $expectedPassword = (string) config('school.admin_password');

        if ($expectedPassword === '' || ! hash_equals($expectedPassword, (string) $request->input('password'))) {
            return redirect()->route('admin.dashboard', ['tka_year' => $tkaYear])
                ->withErrors(['delete_data' => 'Kata sandi admin tidak sesuai. Penghapusan dibatalkan dan tidak ada data yang dihapus.']);
        }

        $deletedStudents = 0;
        DB::transaction(function () use ($tkaYear, &$deletedStudents): void {
            $studentIds = Student::where('tka_year', $tkaYear)->pluck('id');
            $deletedStudents = $studentIds->count();
            if ($deletedStudents > 0) {
                StudentScore::whereIn('student_id', $studentIds)->delete();
                Student::whereIn('id', $studentIds)->delete();
            }
        });

        return redirect()->route('admin.dashboard', ['tka_year' => $tkaYear])
            ->with('delete_result', ['students' => $deletedStudents, 'year' => $tkaYear]);
    }

    public function export(Request $request)
    {
        [$query, $redirect, $year] = $this->buildExportQuery($request);
        if ($redirect) {
            return $redirect;
        }

        $filename = 'rekap-tka-'.$year.'-'.now()->format('Ymd-His').'.csv';
        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, TkaCsvImportService::HEADERS, ',', '"', '');
            $number = 0;
            foreach ($query->with(['scores.subject'])->get() as $student) {
                $scores = $student->scores->sortBy('source_order')->values();
                $slotScore = function (int $index) use ($scores): string {
                    $score = $scores[$index] ?? null;

                    return $score && $score->score !== null ? (string) $score->score : '-';
                };
                $slotCategory = function (int $index) use ($scores): string {
                    $score = $scores[$index] ?? null;

                    return $score && $score->source_category ? $score->source_category : '-';
                };
                $slotSubject = fn (int $index): string => ($scores[$index] ?? null)?->subject?->name ?? '';

                $number++;
                fputcsv($output, [
                    $number,
                    $this->csvSafe($student->participant_number ?? ''),
                    $student->nisn,
                    $this->csvSafe($student->name),
                    $this->csvSafe($student->birth_place ?? ''),
                    $student->birth_date?->format('Y-m-d') ?? '',
                    $slotScore(0), $slotCategory(0),
                    $slotScore(1), $slotCategory(1),
                    $slotScore(2), $slotCategory(2),
                    $this->csvSafe($slotSubject(3)), $slotScore(3), $slotCategory(3),
                    $this->csvSafe($slotSubject(4)), $slotScore(4), $slotCategory(4),
                    '',
                ], ',', '"', '');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function exportPdf(Request $request)
    {
        [$query, $redirect, $year] = $this->buildExportQuery($request);
        if ($redirect) {
            return $redirect;
        }

        $count = (clone $query)->count();
        if ($count > self::PDF_EXPORT_LIMIT) {
            $message = 'Ekspor PDF dibatasi maksimal '.self::PDF_EXPORT_LIMIT.' siswa per berkas. Gunakan filter pencarian atau pilih siswa hingga '.self::PDF_EXPORT_LIMIT.', lalu ekspor kembali. Saat ini terdapat '.$count.' siswa.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()->route('admin.dashboard', $request->only('q', 'page', 'tka_year'))
                ->withErrors(['export' => $message]);
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }
        @ini_set('memory_limit', '512M');

        $students = $query->with(['scores.subject'])->get();
        $scope = $this->exportScope($request);
        $tkaYear = $year;
        $pdf = Pdf::loadView('admin.pdf.students', compact('students', 'scope', 'tkaYear'))->setPaper('a4', 'portrait');

        return $pdf->download('laporan-tka-'.$year.'-'.now()->format('Ymd-His').'.pdf')
            ->header('Cache-Control', 'private, no-store');
    }

    private function buildExportQuery(Request $request): array
    {
        $validated = $request->validate([
            'ids' => ['sometimes', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:students,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'all' => ['sometimes', 'boolean'],
            'tka_year' => ['nullable', 'integer'],
        ]);
        $years = $this->availableYears();
        $year = $this->resolveYear($validated['tka_year'] ?? null, $years);
        $query = Student::query()->where('students.tka_year', $year)->orderBy('students.name')->orderBy('students.id');

        if (! empty($validated['ids'])) {
            $query->whereIn('id', $validated['ids']);
        } elseif (($validated['q'] ?? '') !== '') {
            $term = trim($validated['q']);
            $query->where(fn ($builder) => $builder->where('name', 'like', '%'.$term.'%')->orWhere('nisn', 'like', '%'.$term.'%')->orWhere('participant_number', 'like', '%'.$term.'%')->orWhere('nomor_induk', 'like', '%'.$term.'%'));
        } elseif (! ($validated['all'] ?? false)) {
            return [null, redirect()->route('admin.dashboard', array_filter(['q' => $request->query('q'), 'tka_year' => $year]))
                ->withErrors(['export' => 'Pilih minimal satu siswa terlebih dahulu.']), $year];
        }

        return [$query, null, $year];
    }

    private function availableYears()
    {
        $years = Student::query()->distinct()->orderByDesc('tka_year')->pluck('tka_year')->map(fn ($year) => (int) $year)->values();
        $configured = (int) config('school.tka_year', 2026);
        if (! $years->contains($configured)) {
            $years->push($configured);
            $years = $years->sortDesc()->values();
        }

        return $years;
    }

    private function resolveYear(mixed $value, $years): int
    {
        $year = is_numeric($value) ? (int) $value : (int) config('school.tka_year', 2026);

        return $years->contains($year) ? $year : (int) config('school.tka_year', 2026);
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
