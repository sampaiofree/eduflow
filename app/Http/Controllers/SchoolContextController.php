<?php

namespace App\Http\Controllers;

use App\Services\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SchoolContextController extends Controller
{
    public function __invoke(Request $request, SchoolContext $context): RedirectResponse
    {
        $data = $request->validate(['school_id' => 'required|integer']);
        abort_unless($context->available($request->user())->contains('id', (int) $data['school_id']), 404);
        $request->session()->put('school_context_id', (int) $data['school_id']);

        return redirect()->route($context->current()?->partner_since ? 'filament.admin.pages.dashboard' : 'filament.admin.resources.courses.index');
    }
}
