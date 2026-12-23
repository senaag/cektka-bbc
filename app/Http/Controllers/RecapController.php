<?php

namespace App\Http\Controllers;

use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class RecapController extends Controller
{
    public function index(): View
    {
        $leaders = Student::query()->select('students.id', 'students.name')
            ->selectRaw('SUM(CASE WHEN student_scores.score >= 725 THEN 1 ELSE 0 END) AS special_count')
            ->join('student_scores', 'students.id', '=', 'student_scores.student_id')->groupBy('students.id', 'students.name')
            ->havingRaw('SUM(CASE WHEN student_scores.score >= 725 THEN 1 ELSE 0 END) > 0')
            ->orderByDesc('special_count')->orderBy('students.name')->limit(10)->get();

        $averages = Student::query()->select('students.id', 'students.name')
            ->selectRaw('AVG(student_scores.score) AS score_average, COUNT(student_scores.score) AS score_count')
            ->join('student_scores', 'students.id', '=', 'student_scores.student_id')->groupBy('students.id', 'students.name')
            ->havingRaw('COUNT(student_scores.score) > 0')->orderByDesc('score_average')->orderBy('students.name')->limit(10)->get();

        $this->assignCompetitionRanks($leaders, fn ($student) => (int) $student->special_count);
        $this->assignCompetitionRanks($averages, fn ($student) => number_format((float) $student->score_average, 2, '.', ''));

        return view('recap.index', compact('leaders', 'averages'));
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
