<?php

namespace App\Providers\Filament;

use App\Filament\AdminNavigation;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\PartnerDashboard;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Schools\SchoolResource;
use App\Http\Middleware\EnsureAdministratorIsActive;
use App\Services\PartnerPlatform;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->defaultThemeMode(ThemeMode::Light)
            ->sidebarWidth('16rem')
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(Width::Full)
            ->login()
            ->passwordReset()
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('filament.partner-login', ['open' => app(PartnerPlatform::class)->publicRegistrationAvailable()]))
            ->brandName('EduFlow')
            ->profile(EditProfile::class)
            ->navigation(AdminNavigation::build(...))
            ->navigationGroups([
                NavigationGroup::make(SchoolResource::SCHOOL_NAVIGATION_GROUP)
                    ->collapsible(false)
                    ->extraSidebarAttributes(['class' => 'partner-school-group']),
                NavigationGroup::make(SchoolResource::CATALOG_NAVIGATION_GROUP)->collapsible(false),
                NavigationGroup::make(SchoolResource::FINANCE_NAVIGATION_GROUP)->collapsible(false),
                NavigationGroup::make(SchoolResource::SETTINGS_NAVIGATION_GROUP)
                    ->collapsible()
                    ->extraSidebarAttributes([
                        'x-init' => '$el.classList.contains(\'fi-active\') && $store.sidebar.groupIsCollapsed(label) && $store.sidebar.toggleCollapsedGroup(label)',
                    ]),
            ])
            ->databaseTransactions()
            ->renderHook(PanelsRenderHook::PAGE_END, fn (): View => view('filament.enrollment-access'),
                scopes: [PartnerDashboard::class, ListLeads::class, ViewLead::class, EditCourse::class])
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, function (): View {
                $context = app(SchoolContext::class);
                $mode = $context->adminMode();

                return view('filament.school-context', [
                    'mode' => $mode,
                    'officialId' => app(SchoolCapabilities::class)->officialSchoolId(),
                    'schools' => $mode ? null : $context->available(auth()->user()),
                    'currentSchool' => $context->current(),
                ]);
            })
            ->colors([
                'primary' => '#004DDA',
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,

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
                Authenticate::class,
                EnsureAdministratorIsActive::class,
            ], isPersistent: true);
    }
}
