<?php

namespace App\Providers\Filament;

use App\Filament\Tenant\Pages\CalendarioInterventi;
use App\Filament\Tenant\Pages\DemoPreparation;
use App\Filament\Tenant\Resources\AttendancePoints\AttendancePointResource;
use App\Filament\Tenant\Resources\AttendanceRecords\AttendanceRecordResource;
use App\Filament\Tenant\Resources\AttendanceScans\AttendanceScanResource;
use App\Filament\Tenant\Resources\Clients\ClientResource;
use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use App\Filament\Tenant\Resources\Operators\OperatorResource;
use App\Filament\Tenant\Resources\RecurringInterventionSeries\RecurringInterventionSeriesResource;
use App\Filament\Tenant\Resources\Sites\SiteResource;
use App\Filament\Tenant\Resources\TenantUsers\TenantUserResource;
use App\Filament\Tenant\Widgets\InterventionStatsWidget;
use App\Filament\Tenant\Widgets\LatestAttendanceAnomaliesWidget;
use App\Http\Middleware\InitializeTenantBySlug;
use App\Http\Middleware\PersistTenantSlugInSession;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class TenantPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('tenant')
            ->path('t/{tenant}/admin')
            ->login()
            ->authGuard('tenant_web')
            ->brandName('Gestione Interventi')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->resources([
                AttendancePointResource::class,
                AttendanceRecordResource::class,
                AttendanceScanResource::class,
                ClientResource::class,
                SiteResource::class,
                OperatorResource::class,
                InterventionResource::class,
                RecurringInterventionSeriesResource::class,
                TenantUserResource::class,
            ])
            ->pages([
                Dashboard::class,
                CalendarioInterventi::class,
                DemoPreparation::class,
            ])
            ->widgets([
                AccountWidget::class,
                InterventionStatsWidget::class,
                LatestAttendanceAnomaliesWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                InitializeTenantBySlug::class,
                PersistTenantSlugInSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->persistentMiddleware([
                InitializeTenantBySlug::class,
                PersistTenantSlugInSession::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
