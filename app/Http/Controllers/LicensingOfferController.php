<?php

namespace App\Http\Controllers;

use App\Models\LicensingOffer;
use App\Services\CourseCover;
use App\Services\LicensingOfferWriter;
use App\Services\PartnerPlatform;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class LicensingOfferController extends Controller
{
    public function show(string $publicKey, LicensingOfferWriter $writer): View
    {
        $offer = LicensingOffer::where('public_key', $publicKey)->with(['producer', 'sourceCourse'])->firstOrFail();

        return $this->page($writer->publicOffer($offer->producer->slug, $offer->sourceCourse->slug), $writer);
    }

    public function course(string $school, string $course, LicensingOfferWriter $writer): View
    {
        return $this->page($writer->publicOffer($school, $course), $writer);
    }

    public function preview(string $publicKey, LicensingOfferWriter $writer): View
    {
        $offer = LicensingOffer::where('public_key', $publicKey)->firstOrFail();
        Gate::authorize('view', $offer);

        return $this->page($offer, $writer, true);
    }

    private function page(LicensingOffer $offer, LicensingOfferWriter $writer, bool $preview = false): View
    {
        $items = $writer->items($offer);
        $contents = $offer->sourceCourse->contents()->whereIn('id', $items->pluck('content_id'))->get(['type', 'module_id']);

        return view('public.licensing-offer', ['offer' => $offer, 'school' => $offer->producer, 'counts' => $contents->countBy('type'), 'coverSummary' => CourseCover::contentSummary($contents), 'packages' => $preview ? $offer->packages()->where('enabled', true)->get() : $writer->packages($offer, true), 'preview' => $preview,
            'globalPackages' => app(PartnerPlatform::class)->options()['packages'],
        ]);
    }
}
