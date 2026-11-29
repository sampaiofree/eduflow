<?php

namespace App\Http\Middleware;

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

        return $next($request);
    }
}
