<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\School;
use App\Services\CourseAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class MaterialFailureController extends Controller
{
    public function publicFailure(Request $request, CourseAccess $access, string $school, string $course, int $content): Response
    {
        $record = $access->resolve($school, $course);
        $item = $record->contents()->where('status', 'published')->where('type', 'pdf')->where('material_format', 'images')->findOrFail($content);
        abort_unless($access->material($item, $record, $access->leadId($request, $record) !== null), 404);

        return $this->record($request, $record, $content);
    }

    public function memberFailure(Request $request, CourseAccess $access, School $studentSchool, string $course, int $content): Response
    {
        $lead = $access->member($request, $studentSchool);
        abort_unless($lead, 404);
        $record = $access->memberCourse($studentSchool, $course);
        $plans = $access->memberPlans($lead, $record);
        abort_if($plans === [], 404);
        $item = $record->contents()->where('status', 'published')->where('type', 'pdf')->where('material_format', 'images')->findOrFail($content);
        abort_unless($access->material($item, $record, true, $access->memberContentIds($record, $plans)), 404);

        return $this->record($request, $record, $content);
    }

    public function previewFailure(Request $request, Course $course, int $content): Response
    {
        abort_unless($request->user()?->can('update', $course), 404);
        $course->contents()->where('type', 'pdf')->where('material_format', 'images')->findOrFail($content);

        return $this->record($request, $course, $content);
    }

    private function record(Request $request, Course $course, int $content): Response
    {
        $data = $request->validate([
            'reason' => 'required|in:network,response,timeout,decode,empty,initialization',
            'page' => 'nullable|integer|min:1|max:120',
            'version' => 'required|integer|min:1',
            'source' => 'sometimes|in:r2,laravel',
            'variant' => 'sometimes|in:reading,original',
            'elapsed_ms' => 'sometimes|integer|min:0',
            'reading_reason' => 'sometimes|in:network,timeout',
            'reading_elapsed_ms' => 'sometimes|integer|min:0',
        ]);
        Log::warning('Falha ao abrir apostila', ['school_id' => $course->school_id, 'course_id' => $course->id, 'content_id' => $content] + $data);

        return response()->noContent();
    }
}
