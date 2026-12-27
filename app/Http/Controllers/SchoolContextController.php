<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SchoolContextController extends Controller
{
    public function __invoke(Request $request, SchoolContext $context): RedirectResponse
    {
        $data = $request->validate(['school_id' => 'required|integer', 'mode' => 'sometimes|required|in:platform,school,support']);
        if (isset($data['mode'])) {
            abort_unless($request->user()->is_superadmin, 403);
            $context->switchMode($data['mode'], School::findOrFail($data['school_id']));

            return redirect()->route('filament.admin.pages.dashboard');
        }

        abort_if($context->adminMode() !== null, 403);
        abort_unless($context->available($request->user())->contains('id', (int) $data['school_id']), 404);
        $request->session()->put('school_context_id', (int) $data['school_id']);

        return redirect()->route($context->current()?->partner_since ? 'filament.admin.pages.dashboard' : 'filament.admin.resources.courses.index');
    }
}
