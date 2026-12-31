<?php

namespace App\Http\Middleware;

use App\Filament\Pages\PartnerCatalogPage;
use App\Filament\Pages\PartnerDashboard;
use App\Services\PartnerCatalog;
use App\Services\PartnerPlatform;
use App\Services\SchoolContext;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdministratorIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->canAccessPanel(Filament::getPanel('admin'))) {
            auth()->logout();
            $request->session()->invalidate();
            abort(403, 'Sua conta administrativa está desativada ou sem escola autorizada.');
        }

        if ($request->routeIs('filament.admin.pages.dashboard')) {
            $user = $request->user();
            if ($user && ! $user->is_superadmin && ! $user->schools()->exists() && app(PartnerPlatform::class)->open()) {
                return redirect()->route('partner.create');
            }
        }

        if ($request->routeIs(
            'filament.admin.pages.dashboard', 'filament.admin.pages.partner-dashboard',
            'filament.admin.pages.partner-sales-page', 'filament.admin.pages.partner-payments',
            'filament.admin.pages.partner-credits',
            'filament.admin.pages.my-licenses', 'filament.admin.resources.courses.*',
            'filament.admin.resources.leads.*', 'filament.admin.resources.issued-certificates.*',
            'filament.admin.resources.schools.*',
        )) {
            $partner = app(SchoolContext::class)->currentPartner();
            if ($partner && app(PartnerCatalog::class)->needsFirstCourses($partner)) {
                return redirect()->to(PartnerCatalogPage::getUrl());
            }
            if ($partner && $request->routeIs('filament.admin.pages.dashboard')) {
                return redirect()->to(PartnerDashboard::getUrl());
            }
        }

        return $next($request);
    }
}
