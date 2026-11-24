<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class SupportLoginController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        return $request->user()?->can('manage-support') ? to_route('support.index') : view('support.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        if (strlen($data['password']) > 72 || ! Auth::attempt([
            'email' => Str::lower($data['email']),
            'password' => $data['password'],
            'is_admin' => true,
        ])) {
            throw ValidationException::withMessages(['email' => 'These credentials could not be verified.']);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('support.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
