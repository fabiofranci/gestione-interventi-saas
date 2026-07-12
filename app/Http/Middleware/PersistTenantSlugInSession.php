<?php

namespace App\Http\Middleware;

use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PersistTenantSlugInSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && app(TenantManager::class)->hasCurrent()) {
            $request->session()->put('tenant_slug', app(TenantManager::class)->current()->slug);
        }

        return $next($request);
    }
}
