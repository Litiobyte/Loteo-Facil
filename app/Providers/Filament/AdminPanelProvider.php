<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Widgets\CollectionsTrendChartWidget;
use App\Filament\Admin\Widgets\CommunityStatusWidget;
use App\Filament\Admin\Widgets\DashboardAlertsWidget;
use App\Filament\Admin\Widgets\DashboardMetricsWidget;
use App\Filament\Admin\Widgets\ExpensesByCategoryWidget;
use App\Filament\Admin\Widgets\LatestCollectionsTableWidget;
use App\Filament\Admin\Widgets\TopDelinquentOwnersWidget;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Auth\ResetPassword;
use App\Http\Middleware\EnsureUserIsNotBlocked;
use App\Models\CommunitySetting;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        // Los filtros de todas las tablas del panel admin se muestran en un modal de 2 columnas.
        Table::configureUsing(function (Table $table): void {
            if (Filament::getCurrentPanel()?->getId() !== 'admin') {
                return;
            }

            $table->filtersFormColumns(2);
        });
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->maxContentWidth(Width::Full)
            ->globalSearch(false)
            ->login()
            ->passwordReset(RequestPasswordReset::class, ResetPassword::class)
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): string => view('filament.auth.switch-login-link', [
                    'label' => 'Eres propietario?',
                    'linkText' => 'Ingresar aqui',
                    'routeName' => 'filament.owner.auth.login',
                ])->render(),
            )
            ->colors([
                'primary' => Color::hex('#1E6432'),
                'success' => Color::hex('#1E6432'),
                'warning' => Color::hex('#936000'),
                'danger' => Color::hex('#B42318'),
                'info' => Color::hex('#0B2E57'),
            ])
            ->font('Montserrat')
            ->brandLogo(fn (): Htmlable => view('filament.branding.brand-logo'))
            ->brandLogoHeight('3.5rem')
            ->favicon(fn (): string => CommunitySetting::logoUrl(icon: true))
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.branding.design-tokens')->render()
                    .view('filament.forms.components.lf-datepicker-assets')->render()
                    .view('filament.admin.expenses.toolbar-styles')->render(),
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->pages([])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\Filament\Admin\Widgets')
            ->widgets([
                DashboardMetricsWidget::class,
                DashboardAlertsWidget::class,
                CommunityStatusWidget::class,
                CollectionsTrendChartWidget::class,
                TopDelinquentOwnersWidget::class,
                ExpensesByCategoryWidget::class,
                LatestCollectionsTableWidget::class,
            ])
            ->sidebarWidth('15rem')
            ->sidebarCollapsibleOnDesktop()
            ->collapsedSidebarWidth('5rem')
            ->navigationGroups([
                NavigationGroup::make('Finanzas'),
                NavigationGroup::make('Loteo'),
                NavigationGroup::make('Comunicaciones'),
                NavigationGroup::make('Archivos'),
                NavigationGroup::make('Administración'),
                NavigationGroup::make('Configuración')->collapsed(),
                NavigationGroup::make('Importaciones')->collapsed(),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                EnsureUserIsNotBlocked::class,
                Authenticate::class,
            ]);
    }
}
