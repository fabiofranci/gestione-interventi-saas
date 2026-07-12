<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class OperatorAuthController extends Controller
{
    public function create(): View
    {
        return view('operator.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::guard('tenant_web')->attempt([...$credentials, 'active' => true], $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Credenziali non valide.'])->onlyInput('email');
        }
        $request->session()->regenerate();
        if (! $request->user('tenant_web')->operator?->active) {
            Auth::guard('tenant_web')->logout();

            return back()->withErrors(['email' => 'Utente non associato a un operatore attivo.']);
        }

        return redirect()->intended(route('operator.home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('tenant_web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('operator.login');
    }
}
