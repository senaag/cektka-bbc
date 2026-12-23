<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        abort_unless(in_array(config('school.level'), ['SD', 'SMP', 'SMA', 'SMK'], true), 500, 'SCHOOL_LEVEL harus SD, SMP, SMA, atau SMK.');

        return view('home');
    }
}
