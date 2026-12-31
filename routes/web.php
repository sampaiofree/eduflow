<?php

use App\Http\Controllers\CertificateVerificationController;
use App\Http\Controllers\GlobalCreditsController;
use App\Http\Controllers\LicensingClaimController;
use App\Http\Controllers\LicensingOfferController;
use App\Http\Controllers\MaterialFailureController;
use App\Http\Controllers\PartnerCatalogPreviewController;
use App\Http\Controllers\PartnerRegistrationController;
use App\Http\Controllers\PreviewCourseController;
use App\Http\Controllers\PublicAssetController;
use App\Http\Controllers\PublicCourseController;
use App\Http\Controllers\PublicPixController;
use App\Http\Controllers\PublicRegistrationController;
use App\Http\Controllers\PublicSchoolController;
use App\Http\Controllers\PublicSchoolLegalController;
use App\Http\Controllers\PublicTrackingController;
use App\Http\Controllers\PublicUpsellController;
use App\Http\Controllers\SchoolCertificateTemplateController;
use App\Http\Controllers\SchoolContextController;
use App\Http\Controllers\StudentAccessController;
use App\Http\Controllers\StudentCertificateController;
use App\Http\Middleware\EnsureAdministratorIsActive;
use App\Http\Middleware\EnsureStudentPasswordChanged;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::prefix('admin/escola')->name('partner.')->controller(PartnerRegistrationController::class)->group(function (): void {
    Route::get('cadastro', 'create')->name('create');
    Route::post('cadastro', 'store')->middleware('throttle:5,1')->name('store');
    Route::get('verificar', 'check')->name('check');
    Route::post('verificar', 'verify')->middleware('throttle:12,1,partner-verify:')->name('verify');
    Route::post('reenviar', 'resend')->middleware('throttle:3,1,partner-resend:')->name('resend');
    Route::get('confirmar/{token}', 'show')->name('confirm');
    Route::post('confirmar/{token}', 'confirm')->middleware('throttle:5,1')->name('activate');
});

Route::view('/', 'welcome')->name('home');
Route::get('/creditos-globais', [GlobalCreditsController::class, 'show'])->name('global-credits.show');
Route::get('/creditos-globais/entrar', [GlobalCreditsController::class, 'login'])->name('global-credits.login');
Route::get('/creditos-globais/capas/{offer}', [PublicAssetController::class, 'globalCreditCover'])->whereNumber('offer')->name('global-credits.cover');
Route::middleware(['auth', EnsureAdministratorIsActive::class])->group(function (): void {
    Route::get('/admin/catalogo/{offer}/capa', [PublicAssetController::class, 'partnerCover'])->whereNumber('offer')->name('partner.cover');
    Route::get('/admin/catalogo/{offer}/conteudos/{content}', PartnerCatalogPreviewController::class)->whereNumber(['offer', 'content'])->name('partner.preview');
    Route::get('/admin/catalogo/{offer}/conteudos/{content}/paginas/{page}', [PublicAssetController::class, 'partnerMaterialPage'])->whereNumber(['offer', 'content', 'page'])->name('partner.preview.page');
    Route::post('/admin/context', SchoolContextController::class)->name('admin.context');
    Route::post('/admin/preview/{course}/apostilas/{content}/falha', [MaterialFailureController::class, 'previewFailure'])->whereNumber('content')->middleware('throttle:30,1')->name('preview.material.failure');
    Route::get('/admin/preview/schools/{school}/certificate/arte/{side}', SchoolCertificateTemplateController::class)->whereIn('side', ['front', 'back'])->name('preview.school-certificate.template');
    Route::get('/admin/preview/schools/{school}/certificate/teste/{side}', SchoolCertificateTemplateController::class)->whereIn('side', ['front', 'back'])->middleware('throttle:20,1')->name('preview.school-certificate.test');
    Route::get('/admin/preview/schools/{school}/logo', [PublicAssetController::class, 'previewSchoolLogo'])->name('preview.school-logo');
    Route::get('/admin/preview/{course}/arquivo/{kind}/{id}', [PublicAssetController::class, 'previewFile'])->whereIn('kind', ['logo', 'cover', 'certificate'])->whereNumber('id')->name('preview.asset');
    Route::get('/admin/preview/{course}/apostilas/temporaria', [PublicAssetController::class, 'previewStagedPage'])->name('preview.material.staged');
    Route::get('/admin/preview/{course}/apostilas/{content}/paginas/{page}', [PublicAssetController::class, 'previewMaterialPage'])->whereNumber(['content', 'page'])->name('preview.material.page');
    Route::get('/admin/preview/{course}/{tab?}/{content?}', PreviewCourseController::class)->whereIn('tab', ['apostilas', 'aulas', 'certificados', 'planos', 'apresentacao', 'estudar'])->whereNumber('content')->name('preview.course');
});
Route::get('/licenciamento/ativar/{token}', [LicensingClaimController::class, 'claim'])->name('licensing.claim.show');
Route::post('/licenciamento/ativar/{token}', [LicensingClaimController::class, 'activate'])->middleware('throttle:10,1')->name('licensing.claim.activate');
Route::post('/licenciamento/ativar/{token}/reenviar', [LicensingClaimController::class, 'resend'])->middleware('throttle:3,1')->name('licensing.claim.resend');
Route::get('/licenciamento/{publicKey}/gratuito/{package}', [LicensingClaimController::class, 'freeForm'])->whereNumber('package')->name('licensing.free.form');
Route::post('/licenciamento/{publicKey}/gratuito/{package}', [LicensingClaimController::class, 'requestFree'])->whereNumber('package')->middleware('throttle:5,1')->name('licensing.free.request');
Route::get('/licenciamento/oferta/{publicKey}/capa', [PublicAssetController::class, 'licensingCover'])->name('licensing.cover');
Route::get('/admin/licenciamento/previa/{publicKey}/capa', [PublicAssetController::class, 'previewLicensingCover'])->middleware(['auth', EnsureAdministratorIsActive::class])->name('licensing.preview.cover');
Route::get('/licenciamento/oferta/{publicKey}', [LicensingOfferController::class, 'show'])->name('licensing.show');
Route::get('/{school}/{course}/licenciamento', [LicensingOfferController::class, 'course'])->name('licensing.course');
Route::get('/admin/licenciamento/previa/{publicKey}', [LicensingOfferController::class, 'preview'])->middleware(['auth', EnsureAdministratorIsActive::class])->name('licensing.preview');
Route::get('/{school}/{course}/planos/{plan}/pix', PublicPixController::class)->whereNumber('plan')->middleware('throttle:30,1')->name('public.pix');
Route::get('/{school}/{course}/planos/{plan}/upsell', [PublicUpsellController::class, 'show'])->whereNumber('plan')->name('public.upsell');
Route::post('/{school}/{course}/planos/{plan}/upsell', [PublicUpsellController::class, 'confirm'])->whereNumber('plan')->name('public.upsell.confirm');
Route::get('/{school}/{course}/cadastro/validacao', [PublicRegistrationController::class, 'challenge'])->middleware('throttle:public-challenge')->name('public.registration.challenge');
Route::post('/{school}/{course}/apostilas/{content}/falha', [MaterialFailureController::class, 'publicFailure'])->whereNumber('content')->middleware('throttle:30,1')->name('public.material.failure');
Route::post('/{school}/{course}/cadastro', [PublicRegistrationController::class, 'store'])->middleware('throttle:lead-registration')->name('public.registration.store');
Route::get('/{school:slug}/legal/preferencia/validacao', [PublicTrackingController::class, 'schoolChallenge'])->middleware('throttle:public-challenge')->name('public.school.tracking.challenge');
Route::post('/{school:slug}/legal/preferencia', [PublicTrackingController::class, 'schoolPreference'])->middleware('throttle:tracking-preference')->name('public.school.tracking.preference');
Route::post('/{school}/{course}/rastreamento', [PublicTrackingController::class, 'preference'])->middleware('throttle:tracking-preference')->name('public.tracking.preference');
Route::post('/{school}/{course}/eventos', [PublicTrackingController::class, 'store'])->middleware('throttle:course-events')->name('public.tracking.store');
Route::get('/{school}/{course}/rastreamento/validacao', [PublicTrackingController::class, 'challenge'])->middleware('throttle:public-challenge')->name('public.tracking.challenge');

Route::prefix('{studentSchool}/meus-cursos/{course}')->name('student.study.')->middleware(EnsureStudentPasswordChanged::class)->group(function (): void {
    Route::get('apostilas/{content}/paginas/{page}', [PublicAssetController::class, 'memberMaterialPage'])->whereNumber(['content', 'page'])->name('page');
    Route::post('apostilas/{content}/falha', [MaterialFailureController::class, 'memberFailure'])->whereNumber('content')->middleware('throttle:30,1')->name('failure');
    Route::prefix('certificados')->name('certificates.')
        ->controller(StudentCertificateController::class)->group(function (): void {
            Route::get('conferir', 'conference')->name('conference');
            Route::post('conferencia', 'save')->name('save');
            Route::post('alterar-nome', 'name')->name('name');
            Route::get('previa/{side}', 'preview')->whereIn('side', ['front', 'back'])->middleware('throttle:student-certificate-preview')->name('preview');
            Route::post('emitir', 'issue')->middleware('throttle:student-certificate-issue')->name('issue');
        });
    Route::get('{tab?}/{content?}', [PublicCourseController::class, 'memberStudy'])->whereIn('tab', ['apostilas', 'aulas', 'certificados', 'planos'])->whereNumber('content')->name('course');
});

Route::prefix('{studentSchool}/meus-certificados/{issuedCertificate}')->where(['issuedCertificate' => '[0-9]+'])
    ->name('student.certificates.')->middleware(EnsureStudentPasswordChanged::class)->controller(StudentCertificateController::class)->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::get('imagem/{side}', 'image')->whereIn('side', ['front', 'back'])->name('image');
        Route::get('download/{side}', 'image')->whereIn('side', ['front', 'back'])->name('download');
    });

Route::prefix('{studentSchool}')->where(['studentSchool' => '[a-z0-9-]+'])->name('student.')->controller(StudentAccessController::class)->group(function (): void {
    Route::get('login', 'loginForm')->name('login');
    Route::get('marca-escola', [PublicAssetController::class, 'studentSchoolLogo'])->name('logo');
    Route::post('login', 'login')->middleware('throttle:student-login')->name('login.submit');
    Route::post('logout', 'logout')->name('logout');
    Route::get('alterar-senha', 'changeForm')->name('change');
    Route::post('alterar-senha', 'change')->middleware('throttle:student-change')->name('change.submit');
    Route::get('esqueci-minha-senha', 'recoverForm')->name('recover');
    Route::post('esqueci-minha-senha', 'recover')->middleware('throttle:student-recover')->name('recover.submit');
    Route::get('redefinir-senha', 'resetForm')->name('reset');
    Route::post('redefinir-senha', 'reset')->middleware('throttle:student-reset')->name('reset.submit');
    Route::get('meus-cursos', 'courses')->middleware(EnsureStudentPasswordChanged::class)->name('courses');
});

Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])->group(function (): void {
    Route::get('/verificar-certificado/{schoolId}/{token}', CertificateVerificationController::class)
        ->whereNumber('schoolId')->where('token', '[a-f0-9]{64}')->middleware('throttle:certificate-verification')->name('public.certificate.verify');
    Route::get('/{school}/legal/termos', [PublicSchoolLegalController::class, 'terms'])->name('public.school.terms');
    Route::get('/{school}/legal/privacidade', [PublicSchoolLegalController::class, 'privacy'])->name('public.school.privacy');
    Route::get('/{school:slug}/legal/preferencia', [PublicTrackingController::class, 'schoolStatus'])->middleware('throttle:120,1,school-tracking-status')->name('public.school.tracking.status');
    Route::get('/{school:slug}/pagina/compartilhar.jpg', [PublicSchoolController::class, 'image'])->middleware('throttle:60,1,school-image')->name('public.school.image');
    Route::get('/{school}/{course}/apresentacao/planos/{plan}/ir', [PublicTrackingController::class, 'checkout'])->whereNumber('plan')->name('public.presentation.checkout');
    Route::get('/{school}/{course}/planos/{plan}/ir', [PublicTrackingController::class, 'checkout'])->whereNumber('plan')->name('public.checkout');
    Route::get('/{school}/{course}/arquivo/{kind}/{id}', [PublicAssetController::class, 'publicFile'])->whereIn('kind', ['logo', 'cover', 'certificate'])->whereNumber('id')->name('public.asset');
    Route::get('/{school}/{course}/apostilas/{content}/paginas/{page}', [PublicAssetController::class, 'publicMaterialPage'])->whereNumber(['content', 'page'])->name('public.material.page');
    Route::get('/{school}/{course}/{tab?}/{content?}', PublicCourseController::class)->whereIn('tab', ['apostilas', 'aulas', 'certificados', 'planos', 'apresentacao', 'estudar'])->whereNumber('content')->where('school', '(?!admin(?:/|$)|up(?:/|$)|storage(?:/|$)|livewire(?:/|$))[a-z0-9-]+')->name('public.course');
    Route::get('/{school:slug}', PublicSchoolController::class)
        ->where('school', '(?!(?:'.implode('|', config('eduflow.reserved_slugs')).')$)[a-z0-9-]+')->name('public.school');
});
