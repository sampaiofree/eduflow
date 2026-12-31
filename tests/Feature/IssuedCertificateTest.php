<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Filament\Resources\IssuedCertificates\IssuedCertificateResource;
use App\Filament\Resources\IssuedCertificates\Pages\ListIssuedCertificates;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Leads\RelationManagers\IssuedCertificatesRelationManager;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CertificateIssuer;
use App\Services\CertificateTemplateResolver;
use App\Services\CourseAccess;
use App\Services\CourseDuplication;
use App\Services\IssuedCertificateStatus;
use App\Services\SchoolCertificateTemplateSettings;
use chillerlan\QRCode\QRCode;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

function certificateMap(bool $hasBack = false): array
{
    $text = ['page' => 'front', 'x' => 0.08, 'width' => 0.65, 'font_ratio' => 0.025, 'align' => 'left', 'color' => '#172033'];

    return [
        'student_name' => $text + ['y' => 0.08],
        'course_certificate_title' => $text + ['y' => 0.20],
        'hours' => $text + ['y' => 0.32],
        'cpf' => $text + ['y' => 0.44],
        'start_date' => array_replace($text + ['y' => 0.55], ['page' => $hasBack ? 'back' : 'front']),
        'completion_date' => array_replace($text + ['y' => 0.70], ['page' => $hasBack ? 'back' : 'front']),
        'qr_code' => ['page' => 'front', 'x' => 0.76, 'y' => 0.3, 'size' => 0.23],
    ];
}

function blankCertificatePng(int $width = 1000, int $height = 700): string
{
    $image = imagecreate($width, $height);
    imagecolorallocate($image, 255, 255, 255);
    ob_start();
    imagepng($image);

    return ob_get_clean();
}

function decodeCertificateQr(string $bytes): string
{
    $image = imagecreatefromstring($bytes);
    $size = (int) round(imagesx($image) * 0.23);
    $qr = imagecrop($image, [
        'x' => (int) round(imagesx($image) * 0.76), 'y' => (int) round(imagesy($image) * 0.3),
        'width' => $size, 'height' => $size,
    ]);
    ob_start();
    imagepng($qr);

    return (new QRCode)->readFromBlob(ob_get_clean())->data;
}

function saveIssuanceTemplate(School $school, array $data): School
{
    return app(SchoolCertificateTemplateSettings::class)->save($school, $data,
        app(CertificateTemplateResolver::class)->school($school->fresh())->revision());
}

function issuanceFixture(bool $back = false, bool $enable = true): array
{
    $storage = fakeSchoolStorage();
    [$course, $admin] = managedCourse();
    $png = blankCertificatePng();
    $school = saveIssuanceTemplate($course->school, [
        'template_front_path' => UploadedFile::fake()->createWithContent('frente.png', $png),
        'template_back_path' => $back ? UploadedFile::fake()->createWithContent('verso.png', $png) : null,
        'reviewed_template' => true,
        'layout_map' => $enable ? certificateMap($back) : [],
    ]);
    $school->storageSetting()->update(['public_url' => 'https://media.example.test']);
    $course->setRelation('school', $school)->update(['status' => 'published', 'presentation_enabled' => true, 'certificate_title' => 'Certificado de Gestão']);
    $plan = Plan::factory()->for($course)->active()->create(['price_cents' => 4990, 'certificate_hours' => 40]);
    $enrollment = Enrollment::factory()->for($course)->for($plan)->create(['created_at' => '2026-12-01 09:00:00']);
    $lead = $enrollment->lead;
    $lead->forceFill(['name' => 'João de Araújo', 'email' => 'aluno@example.test', 'password' => Hash::make('Inicial123456')])->save();

    $params = ['studentSchool' => $school->slug, 'course' => $course->slug];
    $routes = fn (string $action, array $query = []): string => route('student.study.certificates.'.$action, $params + $query);

    return [$course, $enrollment, $lead, $routes, $admin, $storage];
}

function logInForCertificate(School $school, string $email = 'aluno@example.test'): void
{
    test()->post(route('student.login.submit', $school->slug), ['identifier' => $email, 'password' => 'Inicial123456'])
        ->assertRedirect(route('student.courses', $school->slug));
}

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-10 12:00:00', config('app.timezone')));
    config(['app.url' => 'https://eduflow.example.test']);
});

test('only the enrolled student can confer and issue an immutable PNG with a public QR', function (): void {
    [$course, $enrollment, $lead, $route] = issuanceFixture(back: true);
    $school = $course->school;
    $course->update(['capture_enabled' => true]);
    $access = app(CourseAccess::class);
    $registration = $access->register($course, ['name' => $lead->name, 'whatsapp' => '+'.$lead->whatsapp_normalized], []);
    $this->withCookie($access->cookieName($course), $registration['token'])->get($route('conference'))->assertForbidden();
    $this->post($route('issue'), ['confirmed' => 1])->assertForbidden();
    logInForCertificate($school);

    $this->get(route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug, 'tab' => 'certificados']))
        ->assertOk()->assertSee('Gerar certificado')->assertDontSee($course->school->certificate_template_front_path);
    $conference = $this->get($route('conference'))->assertOk()->assertSee('João de Araújo')
        ->assertSee('2026-12-01')->assertSee('2026-12-10')->assertSee('R$ 49,90')
        ->assertSeeTextInOrder(['1. Confira seus dados', 'Salvar e atualizar prévia', '2. Confira seu certificado', 'Frente', 'Verso', 'Gerar meu certificado'])
        ->assertSeeText('A emissão usa os dados salvos, e não alterações pendentes neste formulário.');
    $this->assertDatabaseCount('issued_certificates', 0);
    $revision = $conference->viewData('revision');
    $this->from($route('conference'))->post($route('issue'), ['revision' => $revision])->assertSessionHasErrors('confirmed');

    $preview = $this->get($route('preview', ['side' => 'front']))->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
    expect(decodeCertificateQr($preview))->toContain('sem validade');

    $this->post($route('save'), ['show_cpf' => '1', 'cpf' => '529.982.247-25', 'start_date' => '2026-11-27', 'completion_date' => '2026-12-09'])
        ->assertRedirect($route('conference'));
    $draft = IssuedCertificate::sole();
    expect($draft->cpf)->toBe('52998224725')
        ->and($draft->getRawOriginal('cpf'))->not->toBe('52998224725')
        ->and($draft->toArray())->not->toHaveKey('cpf')
        ->and($draft->verification_token)->toBeNull();
    $revision = $this->get($route('conference'))->assertOk()->viewData('revision');
    $this->post($route('issue'), ['confirmed' => '1', 'revision' => $revision])->assertRedirect();
    $issued = IssuedCertificate::issued()->sole();
    $history = ['studentSchool' => $school->slug, 'issuedCertificate' => $issued->id];
    $show = route('student.certificates.show', $history);
    $this->post($route('issue'), ['confirmed' => '1', 'revision' => $revision])->assertRedirect($show);
    $upgrade = Plan::factory()->for($course)->active()->create(['certificate_hours' => 240]);
    Enrollment::factory()->for($course)->for($upgrade, 'plan')->for($lead)->create();
    $this->get($route('conference'))->assertRedirect($show);
    $this->post($route('issue'), ['confirmed' => '1', 'revision' => $revision])->assertRedirect($show);
    $this->assertDatabaseCount('issued_certificates', 1);
    expect($issued->refresh()->hours_snapshot)->toBe(40);
    expect($issued->enrollment_id)->toBe($enrollment->id)
        ->and($issued->getRawOriginal('issued_at'))->toBe('2026-12-10 15:00:00')
        ->and($issued->start_date->toDateString())->toBe('2026-11-27');
    $this->get($show)->assertOk()->assertSee('Baixar frente')->assertSee('Baixar verso')->assertSee($issued->verificationUrl())
        ->assertSeeText(['Seu certificado foi emitido!', '(PNG)', 'Verificação do certificado', 'Copiar link']);
    $frontUrl = route('student.certificates.download', $history + ['side' => 'front']);
    $front = $this->get($frontUrl)->assertOk()->assertDownload('certificado-frente.png')->getContent();
    expect(decodeCertificateQr($front))->toBe($issued->verificationUrl());
    $disk = schoolMediaDisk($course);
    expect($disk->get($issued->front_image_path))->not->toStartWith("\x89PNG")
        ->and(Crypt::decryptString($disk->get($issued->front_image_path)))->toBe($front);

    saveIssuanceTemplate($school, [
        'template_front_path' => UploadedFile::fake()->createWithContent('outra-arte.png', blankCertificatePng()),
        'reviewed_template' => true,
    ]);
    expect($this->get($frontUrl)->assertOk()->getContent())->toBe($front);
    $enrollment->forceFill(['status' => 'revoked'])->save();
    $course->update(['title' => 'Curso renomeado', 'status' => 'archived']);
    $course->school->update(['slug' => 'novo-nome-da-escola']);
    $newHistory = array_replace($history, ['studentSchool' => 'novo-nome-da-escola']);
    $this->get(route('student.courses', 'novo-nome-da-escola'))->assertOk()->assertSee('Certificados emitidos')->assertSee('Certificado de Gestão');
    expect($this->get(route('student.certificates.download', $newHistory + ['side' => 'front']))->assertOk()->getContent())->toBe($front);
    $this->get($issued->verificationUrl())->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Cache-Control', 'no-store, private')->assertSee('João de Araújo')->assertSee('Certificado de Gestão')
        ->assertDontSee('Curso renomeado')->assertDontSee('529.982.247-25')->assertDontSee('aluno@example.test')->assertDontSee('download');
    $otherSchool = School::factory()->create();
    $this->get(route('public.certificate.verify', ['schoolId' => $otherSchool->id, 'token' => $issued->verification_token]))->assertNotFound();
    $this->get(route('public.certificate.verify', ['schoolId' => $school->id, 'token' => str_repeat('a', 64)]))->assertNotFound();
    $this->get(route('public.certificate.verify', ['schoolId' => str_repeat('9', 24), 'token' => $issued->verification_token]))->assertNotFound();
    $school->update(['status' => 'inactive']);
    $this->get($issued->verificationUrl())->assertOk()->assertSee('Certificado não verificável')->assertDontSee('João de Araújo');
});

test('name changes once with acknowledgment, and an unselected CPF is discarded', function (): void {
    [$course, , $lead, $route] = issuanceFixture();
    logInForCertificate($course->school);
    $this->from($route('conference'))->post($route('name'), ['student_name' => 'João Araújo'])
        ->assertSessionHasErrors('name_acknowledged');
    $this->post($route('name'), ['student_name' => '  João   de Araújo ', 'name_acknowledged' => '1'])
        ->assertRedirect($route('conference'));
    $this->assertDatabaseCount('issued_certificates', 0);
    $this->post($route('name'), ['student_name' => 'João Luiz de Araújo', 'name_acknowledged' => '1'])
        ->assertRedirect($route('conference'));
    $this->get($route('conference'))->assertOk()->assertSee('A alteração de nome já foi usada.');
    $this->from($route('conference'))->post($route('name'), ['student_name' => 'João Araújo', 'name_acknowledged' => '1'])
        ->assertSessionHasErrors('student_name');
    expect($lead->fresh()->name)->toBe('João de Araújo');

    $dates = ['start_date' => '2026-12-01', 'completion_date' => '2026-12-10'];
    $this->from($route('conference'))->post($route('save'), ['show_cpf' => '1', 'cpf' => '111.111.111-11'] + $dates)
        ->assertSessionHasErrors('cpf')->assertSessionMissing('_old_input.cpf');
    $this->post($route('save'), ['show_cpf' => '1', 'cpf' => '52998224725'] + $dates)->assertRedirect();
    $this->post($route('save'), ['cpf' => '52998224725'] + $dates)->assertRedirect();
    $draft = IssuedCertificate::sole();
    expect($draft->show_cpf)->toBeFalse()->and($draft->cpf)->toBeNull()
        ->and($draft->student_name)->toBe('João Luiz de Araújo');
});

test('an upgrade before issuance requires confirmation of the new highest hours and keeps a single draft', function (): void {
    [$course, $first, $lead, $route] = issuanceFixture();
    logInForCertificate($course->school);
    $this->post($route('name'), ['student_name' => 'João Luiz de Araújo', 'name_acknowledged' => 1])->assertRedirect($route('conference'));
    $revision = $this->get($route('conference'))->assertOk()->assertSee('40 horas')->viewData('revision');
    $upgrade = Plan::factory()->for($course)->active()->create(['certificate_hours' => 120]);
    $second = Enrollment::factory()->for($course)->for($upgrade, 'plan')->for($lead)->create();

    $this->from($route('conference'))->post($route('issue'), ['confirmed' => 1, 'revision' => $revision])
        ->assertSessionHasErrors('certificate');
    $this->assertDatabaseCount('issued_certificates', 1);
    $this->assertDatabaseHas('issued_certificates', ['status' => 'draft', 'student_name' => 'João Luiz de Araújo']);

    $view = $this->get($route('conference'))->assertOk()->assertSee('120 horas')->assertSee('João Luiz de Araújo');
    $this->post($route('issue'), [
        'confirmed' => 1, 'revision' => $view->viewData('revision'), 'enrollment_id' => $first->id, 'certificate_hours' => 999,
    ])->assertRedirect();
    $issued = IssuedCertificate::sole();
    expect($issued->enrollment_id)->toBe($second->id);
    expect($issued->hours_snapshot)->toBe(120);
});

test('only active enrollments with hours at purchase confer a certificate and changed dates require confirmation', function (): void {
    [$course, $first, $lead, $route] = issuanceFixture();
    $school = $course->school;
    $first->plan->update(['status' => 'inactive']);
    $noCertificate = Plan::factory()->for($course)->active()->create();
    Enrollment::factory()->for($course)->for($noCertificate, 'plan')->for($lead)->create();
    $noCertificate->update(['certificate_hours' => 200]);
    logInForCertificate($school);

    $this->get($route('conference'))->assertOk()->assertSee('2026-12-01');
    $first->forceFill(['status' => 'revoked'])->save();
    $this->get($route('conference'))->assertNotFound();
    $secondPlan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 60]);
    $second = Enrollment::factory()->for($course)->for($secondPlan, 'plan')->for($lead)->create(['created_at' => '2026-12-05 09:00:00']);
    $revision = $this->get($route('conference'))->assertOk()->assertSee('2026-12-05')->viewData('revision');
    $this->travel(1)->days();
    $this->from($route('conference'))->post($route('issue'), ['confirmed' => '1', 'revision' => $revision])->assertSessionHasErrors('certificate');
    $this->from($route('conference'))->post($route('save'), ['start_date' => '2026-12-08', 'completion_date' => '2026-12-07'])
        ->assertSessionHasErrors('start_date');
    $this->from($route('conference'))->post($route('save'), ['start_date' => '2026-12-08', 'completion_date' => '2026-12-12'])
        ->assertSessionHasErrors('completion_date');
    $this->assertDatabaseCount('issued_certificates', 0);

    $response = $this->get($route('conference'))->assertOk();
    expect($response->viewData('completion'))->toBe('2026-12-11');
    $revision = $response->viewData('revision');
    $this->post($route('issue'), ['confirmed' => '1', 'revision' => $revision])->assertRedirect();
    expect(IssuedCertificate::issued()->sole()->enrollment_id)->toBe($second->id);
    $this->post($route('name'), ['student_name' => 'Novo nome', 'name_acknowledged' => 1])->assertConflict();
});

test('a failed second image leaves the draft retryable and another student cannot download the result', function (): void {
    [$course, $enrollment, , $route, , $storage] = issuanceFixture(back: true);
    logInForCertificate($course->school);
    $this->post($route('save'), ['start_date' => '2026-12-02', 'completion_date' => '2026-12-09'])->assertRedirect();
    $revision = $this->get($route('conference'))->viewData('revision');
    $settings = $course->school->storageSetting()->firstOrFail();
    $real = schoolMediaDisk($course);
    $failed = Mockery::mock(FilesystemAdapter::class);
    $failed->shouldReceive('readStream')->andReturnUsing(fn (string $path) => $real->readStream($path));
    $failed->shouldReceive('put')->once()->ordered()->andReturnUsing(fn (string $path, string $data, array $options) => $real->put($path, $data, $options));
    $failed->shouldReceive('put')->once()->ordered()->andReturn(false);
    $storage->replaceDisk($settings, $failed);
    $this->post($route('issue'), ['confirmed' => '1', 'revision' => $revision])
        ->assertRedirect($route('conference'))->assertSessionHasErrors('certificate');
    $draft = IssuedCertificate::sole();
    expect($draft->status)->toBe('draft')->and($draft->front_image_path)->toBeNull()->and($draft->verification_token)->toBeNull();
    $storage->replaceDisk($settings, $real);
    $this->post($route('issue'), ['confirmed' => '1', 'revision' => $revision])->assertRedirect();
    $issued = IssuedCertificate::issued()->sole();
    $this->post(route('student.logout', $course->school->slug));
    $other = Enrollment::factory()->for($course)->for($enrollment->plan)->create()->lead;
    $other->forceFill(['email' => 'outro@example.test', 'password' => Hash::make('Inicial123456')])->save();
    logInForCertificate($course->school, 'outro@example.test');
    $this->get(route('student.certificates.download', ['studentSchool' => $course->school->slug, 'issuedCertificate' => $issued->id, 'side' => 'front']))
        ->assertNotFound();
});

test('admin validates and previews the encrypted school template and course copies inherit the original plan hours', function (): void {
    [$course, $enrollment, $lead] = issuanceFixture(enable: false);
    $school = $course->school;
    $disk = schoolMediaDisk($course);
    $draftTemplate = $school->certificate_template_front_path;
    expect(app(CertificateTemplateResolver::class)->configured($school))->toBeFalse();
    expect($disk->get($draftTemplate))->not->toStartWith("\x89PNG")
        ->and(Crypt::decryptString($disk->get($draftTemplate)))->toBe(blankCertificatePng());
    $invalid = array_replace(certificateMap(), ['qr_code' => ['page' => 'front', 'x' => 0.95, 'y' => 0.3, 'size' => 0.23]]);
    expect(fn () => saveIssuanceTemplate($school, ['layout_map' => $invalid]))->toThrow(ValidationException::class);
    $school = saveIssuanceTemplate($school, ['layout_map' => certificateMap()]);
    expect(fn () => saveIssuanceTemplate($school, ['layout_map' => []]))->toThrow(ValidationException::class);
    $preview = $this->get(route('preview.school-certificate.test', [$school, 'front']))->assertOk()->getContent();
    expect(decodeCertificateQr($preview))->toContain('sem validade');
    $this->assertDatabaseCount('issued_certificates', 0);

    setAdminPanel();
    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('edit', $enrollment->plan)->assertSet('mountedActions.0.name', 'edit')
        ->assertTableActionDataSet(['certificate_hours' => 40]);
    Livewire::test(IssuedCertificatesRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => ViewLead::class])
        ->assertSee('Nenhum certificado emitido');

    $copy = app(CourseDuplication::class)->duplicate($course);
    expect($copy->status)->toBe('draft');
    expect($copy->plans()->sole()->certificate_hours)->toBe(40);
    expect($copy->school->certificate_template_front_path)->toBe($draftTemplate);
    $school = saveIssuanceTemplate($school, [
        'template_front_path' => UploadedFile::fake()->createWithContent('frente.png', blankCertificatePng()),
        'reviewed_template' => true,
    ]);
    expect($copy->school->fresh()->certificate_template_front_path)->toBe($school->certificate_template_front_path)->not->toBe($draftTemplate);
});

test('a newly purchased plan exposes its certificate after the first access password change', function (): void {
    Queue::fake();
    [$course, $existing, , $route] = issuanceFixture();
    $school = $course->school;
    $token = 'ef_'.str_repeat('a', 64);
    $school->forceFill(['enrollment_api_token_hash' => hash('sha256', $token)])->save();
    $response = $this->withToken($token)->postJson(route('api.enrollments.store'), [
        'name' => 'Cecília', 'email' => 'cecilia@example.test', 'whatsapp' => '(27) 99123-4567',
        'course_id' => $course->id, 'plan_id' => $existing->plan_id, 'source' => 'gateway', 'external_reference' => 'VENDA-CERT',
    ])->assertCreated();
    $enrollment = Enrollment::findOrFail($response->json('enrollment_id'));
    expect($enrollment->certificate_hours)->toBe(40);
    $enrollment->lead->forceFill(['password' => Hash::make('Inicial123456')])->save();
    $this->get($route('conference'))->assertForbidden();
    $this->post(route('student.login.submit', $school->slug), ['identifier' => 'cecilia@example.test', 'password' => 'Inicial123456'])
        ->assertRedirect(route('student.change', $school->slug));
    $this->get($route('conference'))->assertRedirect(route('student.change', $school->slug));
    $this->post(route('student.change', $school->slug), ['password' => '123456', 'password_confirmation' => '123456'])
        ->assertRedirect(route('student.courses', $school->slug));
    $this->get($route('conference'))->assertOk()->assertSee('Cecília');
    $this->assertDatabaseCount('issued_certificates', 0);
});

test('an enrollment lost while the files are being written prevents publication and keeps them eligible for cleanup', function (): void {
    [$course, $enrollment, , $route, , $storage] = issuanceFixture();
    logInForCertificate($course->school);
    $revision = $this->get($route('conference'))->assertOk()->viewData('revision');
    $settings = $course->school->storageSetting()->firstOrFail();
    $disk = schoolMediaDisk($course);
    $interrupted = Mockery::mock(FilesystemAdapter::class);
    $interrupted->shouldReceive('readStream')->andReturnUsing(fn (string $path) => $disk->readStream($path));
    $interrupted->shouldReceive('put')->once()->andReturnUsing(function (string $path, string $payload, array $options) use ($disk, $enrollment): bool {
        $enrollment->forceFill(['status' => 'revoked'])->save();

        return $disk->put($path, $payload, $options);
    });
    $storage->replaceDisk($settings, $interrupted);
    $this->post($route('issue'), ['confirmed' => '1', 'revision' => $revision])->assertNotFound();
    $this->assertDatabaseCount('issued_certificates', 0);
    $storage->replaceDisk($settings, $disk);
    $paths = $disk->allFiles('schools/'.$course->school_id.'/courses/'.$course->id.'/certificate-issuance/issued');
    expect($paths)->toHaveCount(1);
    touch($disk->path($paths[0]), now()->subDays(2)->timestamp);
    $this->artisan('eduflow:prune-files', ['--no-interaction' => true])->assertSuccessful();
    $disk->assertMissing($paths[0]);
    $disk->assertExists($course->school->certificate_template_front_path);
});

test('a concurrent request waits for the same issued certificate', function (): void {
    [$course, , $lead, , , $storage] = issuanceFixture();
    $settings = $course->school->storageSetting()->firstOrFail();
    $disk = schoolMediaDisk($course);
    $paused = Mockery::mock(FilesystemAdapter::class);
    $paused->shouldReceive('readStream')->once()->andReturnUsing(fn (string $path) => $disk->readStream($path));
    $paused->shouldReceive('put')->once()->andReturnUsing(function (string $path, string $payload, array $options) use ($disk): bool {
        Fiber::suspend();

        return $disk->put($path, $payload, $options);
    });
    $storage->replaceDisk($settings, $paused);
    $issuer = app(CertificateIssuer::class);
    $revision = $issuer->conference($lead, $course)['revision'];
    $issue = fn (): IssuedCertificate => $issuer->issue($lead, $course, $revision);
    $first = new Fiber($issue);
    $first->start();

    Sleep::fake();
    Sleep::whenFakingSleep(fn () => $first->resume());
    try {
        $second = $issue();
        Sleep::assertSleptTimes(1);
    } finally {
        Sleep::fake(false);
    }

    expect($second->id)->toBe($first->getReturn()->id);
    $this->assertDatabaseCount('issued_certificates', 1);
});

test('an A4 size certificate keeps its original resolution and renders accented names and the QR', function (): void {
    [$course, , $lead, $route] = issuanceFixture();
    saveIssuanceTemplate($course->school, [
        'template_front_path' => UploadedFile::fake()->createWithContent('frente-a4.png', blankCertificatePng(3508, 2480)),
        'reviewed_template' => true,
    ]);
    $lead->forceFill(['name' => 'João Luiz de Araújo e Maria Aparecida Gonçalves de Albuquerque'])->save();
    logInForCertificate($course->school);
    $revision = $this->get($route('conference'))->assertOk()->viewData('revision');
    $this->post($route('issue'), ['confirmed' => '1', 'revision' => $revision])->assertRedirect();
    $issued = IssuedCertificate::issued()->sole();
    $png = $this->get(route('student.certificates.image', [
        'studentSchool' => $course->school->slug, 'issuedCertificate' => $issued->id, 'side' => 'front',
    ]))->assertOk()->getContent();
    expect(array_slice(getimagesizefromstring($png), 0, 2))->toBe([3508, 2480])
        ->and(decodeCertificateQr($png))->toBe($issued->verificationUrl());
});

test('a missing school template prevents issuance even if the student has a right to a certificate', function (): void {
    [$course, , , $route] = issuanceFixture(enable: false);
    logInForCertificate($course->school);

    $this->get(route('student.study.course', [
        'studentSchool' => $course->school->slug, 'course' => $course->slug, 'tab' => 'certificados',
    ]))->assertOk()->assertSee('Emissão temporariamente indisponível.')->assertDontSee('Gerar certificado');
    $this->get($route('conference'))->assertUnprocessable()->assertSee('temporariamente indisponível');
    $this->assertDatabaseCount('issued_certificates', 0);
});

test('administrators can disable and reactivate the same certificate without losing its files or history', function (): void {
    [$course, $enrollment, $lead, $route] = issuanceFixture(back: true);
    logInForCertificate($course->school);
    $revision = $this->get($route('conference'))->viewData('revision');
    $this->post($route('issue'), ['confirmed' => 1, 'revision' => $revision])->assertRedirect();
    $issued = IssuedCertificate::issued()->sole();
    $original = $issued->getRawOriginal();
    $parameters = ['studentSchool' => $course->school->slug, 'issuedCertificate' => $issued->id];
    $show = route('student.certificates.show', $parameters);
    $download = route('student.certificates.download', $parameters + ['side' => 'front']);
    $front = $this->get($download)->assertOk()->getContent();
    setAdminPanel();

    Livewire::test(ListIssuedCertificates::class)
        ->assertCanSeeTableRecords([$issued])
        ->callTableAction('disable', $issued)->assertNotified();
    $this->assertDatabaseHas('issued_certificates', ['id' => $issued->id, 'status' => 'disabled']);
    $this->get($issued->verificationUrl())->assertNotFound()->assertContent('Certificado não encontrado.')
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get($show)->assertOk()->assertSee('Certificado desativado.')->assertDontSee('Baixar frente')
        ->assertDontSee('Link público de verificação')->assertDontSee('<img', false);
    $this->get($download)->assertNotFound();
    $this->get(route('student.certificates.image', $parameters + ['side' => 'back']))->assertNotFound();
    $this->get(route('student.courses', $course->school->slug))->assertOk()->assertSee('Desativado');
    $this->get(route('student.study.course', [
        'studentSchool' => $course->school->slug, 'course' => $course->slug, 'tab' => 'certificados',
    ]))->assertOk()->assertSee('Certificado desativado.')->assertDontSee('Gerar certificado');
    $this->post($route('issue'), ['confirmed' => 1, 'revision' => $revision])->assertRedirect($show);
    $this->post($route('save'), ['start_date' => '2026-12-01', 'completion_date' => '2026-12-10'])->assertConflict();
    $this->post($route('name'), ['student_name' => 'Outro nome', 'name_acknowledged' => 1])->assertConflict();
    $this->get($route('preview', ['side' => 'front']))->assertConflict();
    expect(fn () => app(CertificateIssuer::class)->issue($lead, $course, $revision))
        ->toThrow(HttpException::class);
    expect(fn () => saveIssuanceTemplate($course->school, ['template_front_path' => null]))->toThrow(ValidationException::class);

    $disk = schoolMediaDisk($course);
    foreach ([$issued->front_image_path, $issued->back_image_path] as $path) {
        touch($disk->path($path), now()->subDays(2)->timestamp);
    }
    $this->artisan('eduflow:prune-files', ['--no-interaction' => true])->assertSuccessful();
    $disk->assertExists($issued->front_image_path);
    $disk->assertExists($issued->back_image_path);
    $enrollment->forceFill(['status' => 'revoked'])->save();
    $enrollment->plan->update(['status' => 'inactive']);
    $course->update(['status' => 'archived']);

    Livewire::test(IssuedCertificatesRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => ViewLead::class])
        ->assertCanSeeTableRecords([$issued])->assertSee('Desativado')
        ->callTableAction('activate', $issued)->assertNotified();
    $this->get($issued->verificationUrl())->assertOk()->assertSee('João de Araújo');
    expect($this->get($download)->assertOk()->getContent())->toBe($front);
    $restored = $issued->fresh()->getRawOriginal();
    unset($original['updated_at'], $restored['updated_at']);
    expect($restored)->toBe($original);
    $this->assertDatabaseCount('issued_certificates', 1);
});

test('the administrative list searches identities, filters records and isolates the selected school', function (): void {
    [$course, $enrollment, $lead] = issuanceFixture();
    $lead->forceFill(['name' => 'Aluno Atual', 'email' => 'busca@example.test', 'whatsapp_normalized' => '5527991234567'])->save();
    $active = IssuedCertificate::factory()->state(['enrollment_id' => $enrollment->id])->create([
        'status' => 'issued', 'student_name' => 'Nome Original',
        'certificate_title_snapshot' => 'Gestão', 'course_title_snapshot' => $course->title, 'issued_at' => now('UTC'),
        'verification_token' => str_repeat('b', 64),
    ]);
    $disabled = IssuedCertificate::factory()->create(['status' => 'disabled', 'issued_at' => now('UTC'), 'verification_token' => str_repeat('c', 64)]);
    $draft = IssuedCertificate::factory()->state(['enrollment_id' => Enrollment::factory()->for($course)])->create();
    $otherCourse = Course::factory()->for($course->school)->create();
    $otherEnrollment = Enrollment::factory()->for($otherCourse)->create();
    $sameSchool = IssuedCertificate::factory()->state(['enrollment_id' => $otherEnrollment->id])->create([
        'status' => 'disabled', 'issued_at' => now('UTC'), 'verification_token' => str_repeat('d', 64),
    ]);
    $this->withSession(['school_context_id' => $course->school_id]);
    setAdminPanel();

    $page = Livewire::test(ListIssuedCertificates::class)
        ->assertCanSeeTableRecords([$active, $sameSchool])->assertCanNotSeeTableRecords([$disabled, $draft]);
    foreach (['Nome Original', 'Aluno Atual', 'busca@example.test', '(27) 99123-4567'] as $search) {
        $page->searchTable($search)->assertCanSeeTableRecords([$active])
            ->assertCanNotSeeTableRecords([$sameSchool, $disabled, $draft]);
    }
    $page->searchTable('')->filterTable('status', 'disabled')->assertCanSeeTableRecords([$sameSchool])->assertCanNotSeeTableRecords([$active]);
    $page->resetTableFilters()->filterTable('course_id', $course->id)->assertCanSeeTableRecords([$active])->assertCanNotSeeTableRecords([$sameSchool]);
    expect(fn () => $page->callTableAction('activate', $disabled))
        ->toThrow(ActionNotResolvableException::class);
    $this->assertDatabaseHas('issued_certificates', ['id' => $disabled->id, 'status' => 'disabled']);
});

test('certificate status changes enforce school permissions, exclude drafts and are idempotent', function (): void {
    [$course, $enrollment, , , $admin] = issuanceFixture();
    $issued = IssuedCertificate::factory()->state(['enrollment_id' => $enrollment->id])->create(['status' => 'issued']);
    $service = app(IssuedCertificateStatus::class);
    $other = User::factory()->create();
    $inactive = User::factory()->create(['is_superadmin' => true, 'status' => 'inactive']);
    $foreign = IssuedCertificate::factory()->create(['status' => 'issued']);
    $this->withSession(['school_context_id' => $course->school_id]);

    foreach ([$other, $inactive] as $unauthorized) {
        expect(fn () => $service->setActive($unauthorized, $issued, false))->toThrow(AuthorizationException::class);
    }
    expect(fn () => $service->setActive($admin, $foreign, false))->toThrow(AuthorizationException::class);
    $this->assertDatabaseHas('issued_certificates', ['id' => $issued->id, 'status' => 'issued']);
    $this->assertDatabaseHas('issued_certificates', ['id' => $foreign->id, 'status' => 'issued']);

    $draft = IssuedCertificate::factory()->state(['enrollment_id' => Enrollment::factory()->for($course)])->create();
    expect(fn () => $service->setActive($admin, $draft, false))->toThrow(HttpException::class);
    $service->setActive($admin, $issued, false);
    $updated = $issued->fresh()->updated_at;
    $this->travel(1)->minutes();
    $service->setActive($admin, $issued, false);
    expect($issued->fresh()->updated_at->equalTo($updated))->toBeTrue();
    $this->assertDatabaseHas('issued_certificates', ['id' => $draft->id, 'status' => 'draft']);
    $this->actingAs($other);
    $this->get(IssuedCertificateResource::getUrl('index'))->assertForbidden();
});

test('administrators can permanently delete a finalized certificate after seeing the warning', function (string $status): void {
    [$course, $enrollment] = issuanceFixture();
    $issued = IssuedCertificate::factory()->state(['enrollment_id' => $enrollment->id])->create([
        'status' => $status,
        'verification_token' => str_repeat('e', 64), 'issued_at' => now('UTC'),
    ]);
    $this->withSession(['school_context_id' => $course->school_id]);
    setAdminPanel();

    $page = Livewire::test(ListIssuedCertificates::class)->mountTableAction('delete', $issued);
    expect($page->instance()->getMountedAction()->getModalDescription())->toContain('Esta ação não pode ser desfeita.');
    $this->assertModelExists($issued);
    $page->callMountedTableAction()->assertNotified()->assertCanNotSeeTableRecords([$issued]);

    $this->assertModelMissing($issued);
    $this->assertModelExists($enrollment->plan);
    $this->assertModelExists($enrollment);
    $this->get($issued->verificationUrl())->assertNotFound();
})->with(['issued', 'disabled']);

test('certificate deletion rejects drafts, inactive administrators and records outside the selected school', function (): void {
    [$course, $enrollment, , , $admin] = issuanceFixture();
    $draft = IssuedCertificate::factory()->state(['enrollment_id' => $enrollment->id])->create();
    $foreign = IssuedCertificate::factory()->create(['status' => 'issued']);
    $inactive = User::factory()->create(['is_superadmin' => true, 'status' => 'inactive']);
    $outsider = User::factory()->create();
    $this->withSession(['school_context_id' => $course->school_id]);
    setAdminPanel();

    expect($admin->can('delete', $draft))->toBeFalse();
    expect($admin->can('delete', $foreign))->toBeFalse();
    $draft->forceFill(['status' => 'issued', 'verification_token' => str_repeat('f', 64)])->save();
    expect($inactive->can('delete', $draft))->toBeFalse();
    expect($outsider->can('delete', $draft))->toBeFalse();
    expect(fn () => Livewire::test(ListIssuedCertificates::class)->callTableAction('delete', $foreign))
        ->toThrow(ActionNotResolvableException::class);

    $this->assertModelExists($draft);
    $this->assertModelExists($foreign);
});
