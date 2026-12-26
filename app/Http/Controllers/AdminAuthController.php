<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminAuthController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if ((bool) $request->session()->get('is_admin', false)) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string', 'max:200']]);
        $expectedEmail = (string) config('school.admin_email');
        $expectedPassword = (string) config('school.admin_password');
        $matches = $expectedEmail !== '' && $expectedPassword !== ''
            && hash_equals(mb_strtolower($expectedEmail), mb_strtolower($credentials['email']))
            && hash_equals($expectedPassword, $credentials['password']);

        if (! $matches) {
            return back()->withErrors(['email' => 'Email atau kata sandi tidak sesuai.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->put('is_admin', true);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
