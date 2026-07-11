<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InitializeTenantBySlug
{
    public function __construct(private readonly TenantManager $tenantManager) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Tenant::query()
            ->where('slug', $request->route('tenant'))
            ->where('status', 'active')
            ->firstOrFail();

        $this->tenantManager->initialize($tenant);

        try {
            return $next($request);
        } finally {
            $this->tenantManager->forget();
        }
    }
}
