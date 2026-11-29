<?php

use App\Http\Controllers\PreviewCourseController;
use App\Http\Controllers\PublicAssetController;
use App\Http\Controllers\PublicCourseController;
use App\Http\Controllers\SchoolContextController;
use App\Http\Middleware\EnsureAdministratorIsActive;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::view('/', 'welcome')->name('home');
Route::middleware(['auth', EnsureAdministratorIsActive::class])->group(function (): void {
    Route::post('/admin/context', SchoolContextController::class)->name('admin.context');
    Route::get('/admin/preview/schools/{school}/logo', [PublicAssetController::class, 'previewSchoolLogo'])->name('preview.school-logo');
    Route::get('/admin/preview/{course}/arquivo/{kind}/{id}', [PublicAssetController::class, 'previewFile'])->whereIn('kind', ['logo', 'cover', 'pdf', 'certificate'])->whereNumber('id')->name('preview.asset');
    Route::get('/admin/preview/{course}/{tab?}/{content?}', PreviewCourseController::class)->whereIn('tab', ['apostilas', 'aulas', 'certificados', 'planos'])->whereNumber('content')->name('preview.course');
});
Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])->group(function (): void {
    Route::get('/{school}/{course}/arquivo/{kind}/{id}', [PublicAssetController::class, 'publicFile'])->whereIn('kind', ['logo', 'cover', 'pdf', 'certificate'])->whereNumber('id')->name('public.asset');
    Route::get('/{school}/{course}/{tab?}/{content?}', PublicCourseController::class)->whereIn('tab', ['apostilas', 'aulas', 'certificados', 'planos'])->whereNumber('content')->where('school', '(?!admin(?:/|$)|up(?:/|$)|storage(?:/|$)|livewire(?:/|$))[a-z0-9-]+')->name('public.course');
});
