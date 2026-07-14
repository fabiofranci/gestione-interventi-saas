<?php

namespace App\Providers;

use App\Http\Middleware\InitializeTenantBySlug;
use App\Http\Middleware\PersistTenantSlugInSession;
use App\Http\Responses\TenantAwareLoginResponse;
use App\Models\Operator;
use App\Models\Site;
use App\Models\TenantUser;
use App\Services\TenantManager;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'site' => Site::class,
            'operator' => Operator::class,
            'tenant_user' => TenantUser::class,
        ]);
        $this->app->bind(LoginResponse::class, TenantAwareLoginResponse::class);
        Livewire::setUpdateRoute(function ($handle, string $path) {
            return Route::post($path, $handle)->middleware([
                'web',
                InitializeTenantBySlug::class,
                PersistTenantSlugInSession::class,
            ])->name('operator.');
        });
    }
}
