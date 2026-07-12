<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\URL;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Symfony\Component\HttpFoundation\Response;

class InitializeTenantBySlug
{
    public function __construct(private readonly TenantManager $tenantManager) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $this->resolveSlug($request);

        if ($slug === null) {
            return $next($request);
        }

        if ($this->tenantManager->hasCurrent()) {
            abort_unless($this->tenantManager->current()?->slug === $slug, 404);
            URL::defaults(['tenant' => $slug]);

            return $next($request);
        }

        $tenant = Tenant::query()
            ->where('slug', $slug)
            ->where('status', 'active')
            ->firstOrFail();

        $this->tenantManager->initialize($tenant);

        URL::defaults([
            'tenant' => $tenant->slug,
        ]);

        try {
            return $next($request);
        } finally {
            $this->tenantManager->forget();
        }
    }

    private function resolveSlug(Request $request): ?string
    {
        $routeSlug = $request->route('tenant');

        if (is_string($routeSlug) && filled($routeSlug)) {
            return $routeSlug;
        }

        $livewire = app(HandleRequests::class);
        abort_unless($livewire->isLivewireRequest() || $livewire->isLivewireRoute(), 404);

        $refererPath = parse_url((string) $request->headers->get('referer'), PHP_URL_PATH);

        if (is_string($refererPath) && preg_match('~(?:^|/)t/([^/]+)/~', $refererPath, $matches)) {
            return rawurldecode($matches[1]);
        }

        $sessionSlug = $this->sessionSlug($request);

        return is_string($sessionSlug) && filled($sessionSlug) ? $sessionSlug : null;
    }

    private function sessionSlug(Request $request): mixed
    {
        if (! $request->hasSession()) {
            $session = app(SessionManager::class)->driver();
            if (! $session->isStarted()) {
                $session->setId($request->cookies->get($session->getName()));
                $session->setRequestOnHandler($request);
                $session->start();
            }
            $request->setLaravelSession($session);
        }

        return $request->session()->get('tenant_slug');
    }
}
