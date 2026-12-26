<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\StudentScore;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class RecapController extends Controller
{
    public function index(Request $request): View
    {
        $configuredYear = (int) config('school.tka_year', 2026);
        $years = Student::query()->distinct()->orderByDesc('tka_year')->pluck('tka_year')->map(fn ($year) => (int) $year)->values();
        if (! $years->contains($configuredYear)) {
            $years->push($configuredYear);
            $years = $years->sortDesc()->values();
        }

        $requestedYear = $request->query('tka_year');
        $tkaYear = is_numeric($requestedYear) && $years->contains((int) $requestedYear)
            ? (int) $requestedYear
            : $configuredYear;

        $programs = Student::query()
            ->where('tka_year', $tkaYear)
            ->whereNotNull('program_studi')
            ->where('program_studi', '!=', '')
            ->distinct()
            ->orderBy('program_studi')
            ->pluck('program_studi');
        $selectedProgram = trim((string) $request->query('program_studi', ''));
        if (! $programs->contains($selectedProgram)) {
            $selectedProgram = '';
        }

        $leaders = Student::query()->select('students.id', 'students.name')
            ->selectRaw('SUM(CASE WHEN student_scores.score >= 725 THEN 1 ELSE 0 END) AS special_count')
            ->selectRaw('AVG(CASE WHEN student_scores.score >= 725 THEN student_scores.score END) AS special_average')
            ->join('student_scores', 'students.id', '=', 'student_scores.student_id')
            ->where('students.tka_year', $tkaYear)
            ->when($selectedProgram !== '', fn ($query) => $query->where('students.program_studi', $selectedProgram))
            ->groupBy('students.id', 'students.name')
            ->havingRaw('SUM(CASE WHEN student_scores.score >= 725 THEN 1 ELSE 0 END) > 0')
            ->orderByDesc('special_count')->orderByDesc('special_average')->orderBy('students.name')->limit(10)
            ->with(['specialScores.subject'])
            ->get();

        $averages = Student::query()->select('students.id', 'students.name')
            ->selectRaw('AVG(student_scores.score) AS score_average, COUNT(student_scores.score) AS score_count')
            ->join('student_scores', 'students.id', '=', 'student_scores.student_id')
            ->where('students.tka_year', $tkaYear)
            ->when($selectedProgram !== '', fn ($query) => $query->where('students.program_studi', $selectedProgram))
            ->groupBy('students.id', 'students.name')
            ->havingRaw('COUNT(student_scores.score) > 0')->orderByDesc('score_average')->orderBy('students.name')->limit(10)->get();

        $this->assignCompetitionRanks($leaders, fn ($student) => ((int) $student->special_count).'|'.number_format((float) $student->special_average, 2, '.', ''));
        $this->assignCompetitionRanks($averages, fn ($student) => number_format((float) $student->score_average, 2, '.', ''));

        $subjectAverages = Subject::query()
            ->select('subjects.id', 'subjects.name')
            ->selectRaw('AVG(student_scores.score) AS average_score, COUNT(student_scores.score) AS score_count')
            ->join('student_scores', 'subjects.id', '=', 'student_scores.subject_id')
            ->join('students', 'student_scores.student_id', '=', 'students.id')
            ->where('students.tka_year', $tkaYear)
            ->when($selectedProgram !== '', fn ($query) => $query->where('students.program_studi', $selectedProgram))
            ->whereNotNull('student_scores.score')
            ->groupBy('subjects.id', 'subjects.name')
            ->orderByDesc('average_score')
            ->orderBy('subjects.name')
            ->limit(5)
            ->get();

        $this->assignCompetitionRanks($subjectAverages, fn ($subject) => number_format((float) $subject->average_score, 2, '.', ''));

        $subjectLowestAverages = Subject::query()
            ->select('subjects.id', 'subjects.name')
            ->selectRaw('AVG(student_scores.score) AS average_score, COUNT(student_scores.score) AS score_count')
            ->join('student_scores', 'subjects.id', '=', 'student_scores.subject_id')
            ->join('students', 'student_scores.student_id', '=', 'students.id')
            ->where('students.tka_year', $tkaYear)
            ->when($selectedProgram !== '', fn ($query) => $query->where('students.program_studi', $selectedProgram))
            ->whereNotNull('student_scores.score')
            ->groupBy('subjects.id', 'subjects.name')
            ->orderBy('average_score')
            ->orderBy('subjects.name')
            ->limit(5)
            ->get();

        $this->assignCompetitionRanks($subjectLowestAverages, fn ($subject) => number_format((float) $subject->average_score, 2, '.', ''));

        $requiredSubjects = Subject::whereIn('name', ['Bahasa Indonesia', 'Bahasa Inggris', 'Matematika'])->pluck('id', 'name');
        $topScores = [];

        foreach (['Bahasa Indonesia', 'Bahasa Inggris', 'Matematika'] as $subjectName) {
            if (! isset($requiredSubjects[$subjectName])) {
                $topScores[$subjectName] = collect();
                continue;
            }

            $topScores[$subjectName] = StudentScore::query()
                ->select('student_scores.score', 'students.name')
                ->join('students', 'students.id', '=', 'student_scores.student_id')
                ->where('students.tka_year', $tkaYear)
                ->when($selectedProgram !== '', fn ($query) => $query->where('students.program_studi', $selectedProgram))
                ->where('student_scores.subject_id', $requiredSubjects[$subjectName])
                ->whereNotNull('student_scores.score')
                ->orderByDesc('student_scores.score')
                ->orderBy('students.name')
                ->limit(5)
                ->get();

            $this->assignCompetitionRanks($topScores[$subjectName], fn ($score) => number_format((float) $score->score, 2, '.', ''));
        }

        return view('recap.index', compact('leaders', 'averages', 'subjectAverages', 'subjectLowestAverages', 'topScores', 'tkaYear', 'years', 'programs', 'selectedProgram'));
    }

    private function assignCompetitionRanks(Collection $rows, callable $metric): void
    {
        $rank = 0;
        $position = 0;
        $previous = null;
        $hasPrevious = false;

        foreach ($rows as $row) {
            $position++;
            $value = $metric($row);
            if (! $hasPrevious || $value !== $previous) {
                $rank = $position;
                $previous = $value;
                $hasPrevious = true;
            }
            $row->setAttribute('rank', $rank);
        }
    }
}
