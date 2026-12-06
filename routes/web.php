<?php

use App\Http\Controllers\MaterialFailureController;
use App\Http\Controllers\PreviewCourseController;
use App\Http\Controllers\PublicAssetController;
use App\Http\Controllers\PublicCourseController;
use App\Http\Controllers\PublicRegistrationController;
use App\Http\Controllers\PublicSchoolLegalController;
use App\Http\Controllers\PublicTrackingController;
use App\Http\Controllers\SchoolContextController;
use App\Http\Middleware\EnsureAdministratorIsActive;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::view('/', 'welcome')->name('home');
Route::middleware(['auth', EnsureAdministratorIsActive::class])->group(function (): void {
    Route::post('/admin/context', SchoolContextController::class)->name('admin.context');
    Route::post('/admin/preview/{course}/apostilas/{content}/falha', [MaterialFailureController::class, 'previewFailure'])->whereNumber('content')->middleware('throttle:30,1')->name('preview.material.failure');
    Route::get('/admin/preview/schools/{school}/logo', [PublicAssetController::class, 'previewSchoolLogo'])->name('preview.school-logo');
    Route::get('/admin/preview/{course}/arquivo/{kind}/{id}', [PublicAssetController::class, 'previewFile'])->whereIn('kind', ['logo', 'cover', 'certificate', 'testimonial'])->whereNumber('id')->name('preview.asset');
    Route::get('/admin/preview/{course}/apostilas/temporaria', [PublicAssetController::class, 'previewStagedPage'])->name('preview.material.staged');
    Route::get('/admin/preview/{course}/apostilas/{content}/paginas/{page}', [PublicAssetController::class, 'previewMaterialPage'])->whereNumber(['content', 'page'])->name('preview.material.page');
    Route::get('/admin/preview/{course}/{tab?}/{content?}', PreviewCourseController::class)->whereIn('tab', ['apostilas', 'aulas', 'certificados', 'planos', 'apresentacao', 'estudar'])->whereNumber('content')->name('preview.course');
});
Route::get('/{school}/{course}/cadastro/validacao', [PublicRegistrationController::class, 'challenge'])->middleware('throttle:public-challenge')->name('public.registration.challenge');
Route::post('/{school}/{course}/apostilas/{content}/falha', [MaterialFailureController::class, 'publicFailure'])->whereNumber('content')->middleware('throttle:30,1')->name('public.material.failure');
Route::post('/{school}/{course}/cadastro', [PublicRegistrationController::class, 'store'])->middleware('throttle:lead-registration')->name('public.registration.store');
Route::post('/{school}/{course}/rastreamento', [PublicTrackingController::class, 'preference'])->middleware('throttle:tracking-preference')->name('public.tracking.preference');
Route::post('/{school}/{course}/eventos', [PublicTrackingController::class, 'store'])->middleware('throttle:course-events')->name('public.tracking.store');
Route::get('/{school}/{course}/rastreamento/validacao', [PublicTrackingController::class, 'challenge'])->middleware('throttle:public-challenge')->name('public.tracking.challenge');

Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])->group(function (): void {
    Route::get('/{school}/legal/termos', [PublicSchoolLegalController::class, 'terms'])->name('public.school.terms');
    Route::get('/{school}/legal/privacidade', [PublicSchoolLegalController::class, 'privacy'])->name('public.school.privacy');
    Route::get('/{school}/{course}/apresentacao/planos/{plan}/ir', [PublicTrackingController::class, 'checkout'])->whereNumber('plan')->name('public.presentation.checkout');
    Route::get('/{school}/{course}/planos/{plan}/ir', [PublicTrackingController::class, 'checkout'])->whereNumber('plan')->name('public.checkout');
    Route::get('/{school}/{course}/arquivo/{kind}/{id}', [PublicAssetController::class, 'publicFile'])->whereIn('kind', ['logo', 'cover', 'certificate', 'testimonial'])->whereNumber('id')->name('public.asset');
    Route::get('/{school}/{course}/apostilas/{content}/paginas/{page}', [PublicAssetController::class, 'publicMaterialPage'])->whereNumber(['content', 'page'])->name('public.material.page');
    Route::get('/{school}/{course}/{tab?}/{content?}', PublicCourseController::class)->whereIn('tab', ['apostilas', 'aulas', 'certificados', 'planos', 'apresentacao', 'estudar'])->whereNumber('content')->where('school', '(?!admin(?:/|$)|up(?:/|$)|storage(?:/|$)|livewire(?:/|$))[a-z0-9-]+')->name('public.course');
});
