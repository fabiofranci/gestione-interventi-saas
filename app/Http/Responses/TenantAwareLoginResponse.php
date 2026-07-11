<?php

namespace App\Http\Responses;

use App\Services\TenantManager;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class TenantAwareLoginResponse implements LoginResponse
{
    public function __construct(private readonly TenantManager $tenantManager) {}

    public function toResponse($request): RedirectResponse|Redirector
    {
        if (Filament::getCurrentOrDefaultPanel()->getId() !== 'tenant') {
            return redirect()->intended(Filament::getUrl());
        }

        $slug = $this->tenantManager->current()?->slug
            ?? $request->session()->get('tenant_slug');

        abort_unless(is_string($slug) && filled($slug), 404);

        return redirect()->intended(route('filament.tenant.pages.dashboard', [
            'tenant' => $slug,
        ]));
    }
}
