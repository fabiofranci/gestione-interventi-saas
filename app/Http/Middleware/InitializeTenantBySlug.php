<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Symfony\Component\HttpFoundation\Response;

class InitializeTenantBySlug
{
    public function __construct(private readonly TenantManager $tenantManager) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $this->resolveSlug($request);

        $tenant = Tenant::query()
            ->where('slug', $slug)
            ->where('status', 'active')
            ->firstOrFail();

        $this->tenantManager->initialize($tenant);

        URL::defaults([
            'tenant' => $tenant->slug,
        ]);

        $request->session()->put('tenant_slug', $tenant->slug);

        $livewireRequests = app(HandleRequests::class);

        if ($livewireRequests->isLivewireRequest() || $livewireRequests->isLivewireRoute()) {
            app()->terminating(fn () => $this->tenantManager->forget());

            return $next($request);
        }

        try {
            return $next($request);
        } finally {
            $this->tenantManager->forget();
        }
    }

    private function resolveSlug(Request $request): string
    {
        $routeSlug = $request->route('tenant');

        if (is_string($routeSlug) && filled($routeSlug)) {
            return $routeSlug;
        }

        $refererPath = parse_url((string) $request->headers->get('referer'), PHP_URL_PATH);

        if (is_string($refererPath) && preg_match('~(?:^|/)t/([^/]+)/~', $refererPath, $matches)) {
            return rawurldecode($matches[1]);
        }

        $sessionSlug = $request->session()->get('tenant_slug');

        abort_unless(is_string($sessionSlug) && filled($sessionSlug), 404);

        return $sessionSlug;
    }
}
