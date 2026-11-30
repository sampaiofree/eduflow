<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\BrandColor;
use Illuminate\Http\Response;

class PublicSchoolLegalController extends Controller
{
    public function terms(string $school): Response
    {
        return $this->renderDocument($school, false);
    }

    public function privacy(string $school): Response
    {
        return $this->renderDocument($school, true);
    }

    private function renderDocument(string $slug, bool $isPrivacy): Response
    {
        $school = School::where('slug', $slug)->where('status', 'active')->firstOrFail();
        $title = $isPrivacy ? 'Política de Privacidade' : 'Termos de Uso';
        $text = $isPrivacy ? $school->effectivePrivacyText() : $school->effectiveTermsText();
        $brandInk = app(BrandColor::class)->onSurface($school->primary_color);

        return response()->view('public.school-legal', compact('school', 'title', 'text', 'isPrivacy', 'brandInk'))
            ->header('Cache-Control', 'private, no-store');
    }
}
