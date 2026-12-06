<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $fields = filter_var($credentials['login'], FILTER_VALIDATE_EMAIL)
            ? ['email', 'username']
            : ['username', 'nis'];

        $authenticated = false;

        foreach ($fields as $field) {
            if (Auth::attempt([$field => $credentials['login'], 'password' => $credentials['password']])) {
                $authenticated = true;
                break;
            }
        }

        if (! $authenticated) {
            return back()
                ->withErrors(['login' => 'Username atau password tidak valid.'])
                ->onlyInput('login');
        }

        if (! $request->user()->isAccountActive()) {
            Auth::logout();

            return back()
                ->withErrors(['login' => 'Akun Anda telah dinonaktifkan. Hubungi admin rayon.'])
                ->onlyInput('login');
        }

        $request->session()->regenerate();

        if ($request->user()->must_change_password) {
            return to_route('password.edit');
        }

        return to_route('dashboard');
    }

    public function editPassword(): View
    {
        return view('auth.password');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ]);

        return back()->with('success', 'Password berhasil diperbarui.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
