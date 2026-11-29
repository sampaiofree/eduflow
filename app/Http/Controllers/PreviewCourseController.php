<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PreviewCourseController extends Controller
{
    public function __invoke(Request $request, Course $course, PublicCourseController $public, ?string $tab = null, ?string $content = null): View|RedirectResponse
    {
        abort_unless($request->user()?->can('update', $course), 404);

        return $public->renderCourse($request, $course, $tab, $content, true);
    }
}
