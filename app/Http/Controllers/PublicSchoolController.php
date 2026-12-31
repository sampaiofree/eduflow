<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\BrandColor;
use App\Services\CourseTracking;
use App\Services\PartnerPlatform;
use App\Services\SchoolBanners;
use App\Services\SchoolShareImage;
use App\Services\SchoolShowcase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicSchoolController extends Controller
{
    public function __construct(private PartnerPlatform $platform) {}

    public function __invoke(Request $request, School $school, SchoolShowcase $showcase, BrandColor $colors, CourseTracking $tracking): Response
    {
        $this->ensureVisible($school);

        $query = $request->query('q');
        $search = is_string($query) ? mb_substr(trim($query), 0, 255) : '';
        $attribution = $tracking->navigationAttribution($request, $school);
        $catalog = $showcase->catalog($school, $search, $attribution);
        $catalog['courses']->appends($attribution)->fragment('cursos');
        $page = $school->school_page ?? [];
        $canonical = route('public.school', $school->slug);

        return response()->view('public.school', $catalog + compact('school', 'search', 'attribution', 'page', 'canonical') + [
            'description' => ($page['description'] ?? null) ?: 'Conheça os cursos da '.$school->name.', descubra o que você vai aprender e escolha por onde começar.',
            'banner' => SchoolBanners::url($page['banner'] ?? 'estudos'),
            'brandInk' => $colors->onSurface($school->primary_color),
            'primaryForeground' => $colors->foreground($school->primary_color),
            'ctaForeground' => $colors->foreground($school->cta_color),
            'catalogUrl' => route('public.school', [$school->slug] + $attribution).'#cursos',
            'loginUrl' => route('student.login', $school->slug),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function image(School $school, SchoolShareImage $image): Response
    {
        $this->ensureVisible($school);

        return response($image->render($school), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function ensureVisible(School $school): void
    {
        abort_if($school->status !== 'active' || $this->platform->missingSupport($school), 404);
    }
}
