<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireVerifiedStudent
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->session()->has('verified_student_id'), 403);

        return $next($request);
    }
}
