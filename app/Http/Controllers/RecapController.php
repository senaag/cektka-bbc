<?php

namespace App\Http\Controllers;

use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RecapController extends Controller
{
    public function index(): View
    {
        $leaders = Student::query()->select('students.id', 'students.name')
            ->selectRaw('SUM(CASE WHEN student_scores.score >= 725 THEN 1 ELSE 0 END) AS special_count')
            ->join('student_scores', 'students.id', '=', 'student_scores.student_id')->groupBy('students.id', 'students.name')
            ->orderByDesc('special_count')->orderBy('students.name')->limit(10)->get();

        $averages = Student::query()->select('students.id', 'students.name')
            ->selectRaw('AVG(student_scores.score) AS score_average, COUNT(student_scores.score) AS score_count')
            ->join('student_scores', 'students.id', '=', 'student_scores.student_id')->groupBy('students.id', 'students.name')
            ->havingRaw('COUNT(student_scores.score) > 0')->orderByDesc('score_average')->orderBy('students.name')->limit(10)->get();

        return view('recap.index', compact('leaders', 'averages'));
    }
}
