<?php

namespace App\Http\Middleware;

use App\Models\Lead;
use App\Models\School;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureStudentPasswordChanged
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('student');
        $lead = $guard->user();
        $school = $request->route('studentSchool');
        if ($lead instanceof Lead && $school instanceof School && $lead->school_id === $school->id && $lead->must_change_password) {
            $valid = $lead->password && $lead->temporary_password_expires_at?->isFuture()
                && $request->session()->get('student_password_version') === $guard->hashPasswordForCookie($lead->password);
            if (! $valid) {
                $guard->logout();
                $request->session()->forget('student_password_version');
                $request->session()->regenerate(true);
            }

            return redirect()->route($valid ? 'student.change' : 'student.login', $school->slug)
                ->header('Cache-Control', 'private, no-store');
        }

        return $next($request);
    }
}
