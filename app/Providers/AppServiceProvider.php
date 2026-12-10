<?php

namespace App\Providers;

use App\Models\School;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Route::bind('studentSchool', fn (string $slug): School => School::where('slug', $slug)->where('status', 'active')->firstOrFail());

        foreach (['lead-registration' => 10, 'public-challenge' => 60, 'tracking-preference' => 30, 'course-events' => 120] as $name => $attempts) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($attempts)->by($request->route('school').'|'.$request->ip()));
        }

        foreach (['login' => [30, 1], 'change' => [10, 1], 'recover' => [5, 15], 'reset' => [15, 1]] as $action => [$attempts, $minutes]) {
            RateLimiter::for('student-'.$action, fn (Request $request): Limit => Limit::perMinutes($minutes, $attempts)
                ->by(($request->route('studentSchool')->slug ?? $request->route('studentSchool')).'|'.$request->ip()));
        }

        RateLimiter::for('certificate-verification', fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip()));
        foreach (['preview' => 60, 'issue' => 15] as $action => $attempts) {
            RateLimiter::for('student-certificate-'.$action, fn (Request $request): Limit => Limit::perMinute($attempts)
                ->by($request->user('student')?->id ?? $request->ip()));
        }

        Password::defaults(fn () => Password::min(12)->letters()->numbers());
    }
}
