<?php

namespace App\Http\Controllers;

use App\Services\OperatorDeviceService;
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

    public function store(Request $request, OperatorDeviceService $devices): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string'], 'device_token' => ['required', 'string', 'min:32', 'max:255']]);
        $credentials = ['email' => $validated['email'], 'password' => $validated['password']];
        if (! Auth::guard('tenant_web')->attempt([...$credentials, 'active' => true], $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Credenziali non valide.'])->onlyInput('email');
        }
        $request->session()->regenerate();
        if (! $request->user('tenant_web')->operator?->active) {
            Auth::guard('tenant_web')->logout();

            return back()->withErrors(['email' => 'Utente non associato a un operatore attivo.']);
        }
        $devices->identify($request->user('tenant_web')->operator, $validated['device_token'], $request, true);
        $request->session()->put('operator_online_authenticated_at', now()->toIso8601String());

        return redirect()->intended(route('operator.home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('tenant_web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('operator.login')->with('success', 'Sessione chiusa e dati locali eliminati.');
    }
}
