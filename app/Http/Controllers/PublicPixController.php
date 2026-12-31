<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\CourseAccess;
use App\Services\LicenseBalance;
use App\Services\LicensedCourseComposition;
use App\Services\PixCheckout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicPixController extends Controller
{
    public function __invoke(Request $request, CourseAccess $access, PixCheckout $checkout, string $school, string $course, string $plan): JsonResponse
    {
        $record = $access->resolve($school, $course);
        $owner = $record->school;
        $offer = $record->plans()->where('school_id', $owner->id)->where('status', 'active')->where('checkout_mode', 'pix')
            ->findOrFail($plan)->setRelation('course', $record)->setRelation('school', $owner);

        abort_unless(Plan::supportsPix($owner) && app(LicenseBalance::class)->admitsNewEnrollments($record)
            && app(LicensedCourseComposition::class)->planEligible($offer, true), 404);

        $member = $access->member($request, $owner);
        abort_if($member && in_array($offer->id, $access->memberPlans($member, $record), true), 409);

        try {
            $payment = $checkout->forBuyer($offer);
        } catch (ValidationException) {
            abort(404, 'Pix indisponível. Entre em contato com a escola.');
        }

        return response()->json($payment, headers: ['Cache-Control' => 'private, no-store']);
    }
}
