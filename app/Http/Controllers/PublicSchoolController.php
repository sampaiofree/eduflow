<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\BrandColor;
use App\Services\PartnerPlatform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicSchoolController extends Controller
{
    public function __invoke(Request $request, School $school, PartnerPlatform $platform, BrandColor $colors): Response
    {
        abort_if($school->status !== 'active' || $platform->missingSupport($school), 404);

        $query = $request->query('q');
        $search = is_string($query) ? mb_substr(trim($query), 0, 255) : '';
        $courses = $school->courses()->publiclyVisible()->withCoverCounts()
            ->whereDoesntHave('courseLicenses.schoolLicense', fn (Builder $licenses): Builder => $licenses->commerciallyBlocked())
            ->when($search !== '', fn (Builder $courses): Builder => $courses->where('title', 'like', '%'.$search.'%'))
            ->orderBy('title')->orderBy('id')->paginate(12)->appends($search === '' ? [] : ['q' => $search]);

        return response()->view('public.school', compact('school', 'courses', 'search') + [
            'brandInk' => $colors->onSurface($school->primary_color),
            'primaryForeground' => $colors->foreground($school->primary_color),
            'ctaForeground' => $colors->foreground($school->cta_color),
        ])->header('Cache-Control', 'private, no-store');
    }
}
