<?php

namespace App\Http\Middleware;

use App\Filament\Pages\PartnerDashboard;
use App\Services\PartnerPlatform;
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
            if (PartnerDashboard::canAccess()) {
                return redirect()->to(PartnerDashboard::getUrl());
            }
        }

        return $next($request);
    }
}
