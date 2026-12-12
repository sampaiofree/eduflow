<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\CertificatesRelationManager;
use App\Filament\Resources\Schools\Pages\ManageCertificateTemplate;
use App\Models\Certificate;
use App\Models\Content;
use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use App\Models\Module;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CertificateIssuer;
use App\Services\CertificateMedia;
use App\Services\CertificateRenderer;
use App\Services\CertificateTemplateResolver;
use App\Services\CourseDuplication;
use App\Services\CourseFiles;
use App\Services\CourseRecordWriter;
use App\Services\MediaUnavailable;
use App\Services\SchoolCertificateTemplateSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function universalMap(bool $curriculum = false): array
{
    $text = ['page' => 'front', 'x' => 0.08, 'width' => 0.65, 'font_ratio' => 0.025, 'align' => 'center', 'color' => '#172033'];
    $map = [
        'student_name' => $text + ['y' => 0.2],
        'course_certificate_title' => $text + ['y' => 0.4],
        'hours' => $text + ['y' => 0.6],
        'qr_code' => ['page' => 'front', 'x' => 0.76, 'y' => 0.3, 'size' => 0.23],
    ];
    if ($curriculum) {
        $map['curriculum'] = array_replace($text, ['page' => 'back', 'y' => 0.1, 'width' => 0.8, 'height' => 0.75, 'bold' => true, 'line_spacing' => 1.3, 'auto_fit' => true]);
    }

    return $map;
}

function universalArt(): UploadedFile
{
    $image = imagecreatetruecolor(1000, 700);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    ob_start();
    imagepng($image);

    return UploadedFile::fake()->createWithContent('arte.png', ob_get_clean());
}

function saveUniversalTemplate(School $school, array $data): School
{
    return app(SchoolCertificateTemplateSettings::class)->save($school, $data,
        app(CertificateTemplateResolver::class)->school($school->fresh())->revision());
}

function universalFixture(bool $curriculum = false): array
{
    fakeSchoolStorage();
    [$course, $admin] = managedCourse();
    $school = saveUniversalTemplate($course->school, [
        'template_front_path' => universalArt(), 'template_back_path' => $curriculum ? universalArt() : null,
        'reviewed_template' => true, 'layout_map' => universalMap($curriculum),
    ]);
    $course->setRelation('school', $school);
    $plan = Plan::factory()->for($course)->active()->create();
    $certificate = app(CourseRecordWriter::class)->save($course, Certificate::class, [
        'title' => 'Certificação básica', 'hours' => 20, 'requirements' => 'Concluir a formação.',
        'model_image_path' => app(CourseFiles::class)->store(UploadedFile::fake()->image('comercial.png'), $course, 'certificates'),
        'status' => 'published', 'plan_ids' => [$plan->id], 'issue_enabled' => true,
    ]);
    $course->update(['status' => 'published', 'certificate_title' => 'Auxiliar Administrativo e Informática']);
    $enrollment = Enrollment::factory()->for($course)->for($plan)->create();
    $lead = $enrollment->lead;
    $lead->forceFill(['name' => 'Mariana Gonçalves de Araújo e Albuquerque', 'password' => Hash::make('Inicial123456')])->save();

    return [$course, $certificate, $plan, $enrollment, $lead, $admin];
}

beforeEach(function (): void {
    $this->travelTo('2026-12-11 12:00:00');
    config(['app.url' => 'https://eduflow.example.test']);
});

test('a school can prepare an incomplete model and only ready models become the default for new certificates', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $resolver = app(CertificateTemplateResolver::class);
    $school = saveUniversalTemplate($course->school, ['template_front_path' => universalArt(), 'reviewed_template' => true, 'layout_map' => []]);
    expect($resolver->ready($resolver->school($school)))->toBeFalse();
    $writer = app(CourseRecordWriter::class);
    $old = $writer->save($course, Certificate::class, ['title' => 'Existente', 'hours' => 20]);
    expect($old->template_mode)->toBe('custom');
    expect(fn () => $writer->save($course, Certificate::class, ['template_mode' => 'school_default'], $old))
        ->toThrow(ValidationException::class);

    $school = saveUniversalTemplate($school, ['layout_map' => universalMap()]);
    $new = $writer->save($course, Certificate::class, ['title' => 'Novo', 'hours' => 40]);
    expect($new->template_mode)->toBe('school_default')->and($new->layout_map)->toBeNull()
        ->and($new->template_front_path)->toBeNull()->and($new->issue_enabled)->toBeFalse();
    expect($old->fresh()->template_mode)->toBe('custom');
    expect(Crypt::decryptString(schoolMediaDisk($course)->get($school->certificate_template_front_path)))->toStartWith("\x89PNG");
});

test('default certificates share live configuration while personal settings survive mode switches and copies', function (): void {
    [$course, $certificate] = universalFixture();
    $writer = app(CourseRecordWriter::class);
    $custom = $writer->save($course, Certificate::class, [
        'template_mode' => 'custom', 'issue_enabled' => false, 'template_front_path' => universalArt(),
        'curriculum_text' => 'Grade própria',
    ], $certificate);
    $custom = $writer->save($course, Certificate::class, ['layout_map' => universalMap(), 'issue_enabled' => true], $custom);
    $path = $custom->template_front_path;
    $inherited = $writer->save($course, Certificate::class, ['template_mode' => 'school_default'], $custom);
    $school = saveUniversalTemplate($course->school, ['layout_map' => array_replace_recursive(universalMap(), ['student_name' => ['align' => 'right']])]);
    $resolver = app(CertificateTemplateResolver::class);
    expect($resolver->resolve($inherited)->layout_map['student_name']['align'])->toBe('right');
    $custom = $writer->save($course, Certificate::class, ['template_mode' => 'custom'], $inherited);
    expect($custom->template_front_path)->toBe($path)->and($custom->curriculum_text)->toBe('Grade própria')
        ->and($resolver->resolve($custom)->layout_map['student_name']['align'])->toBe('center');
    $writer->save($course, Certificate::class, ['template_mode' => 'school_default'], $custom);
    $copy = app(CourseDuplication::class)->duplicate($course)->certificates()->sole();
    expect($copy->template_mode)->toBe('school_default')->and($copy->issue_enabled)->toBeFalse();
    expect($resolver->resolve($copy)->template_front_path)->toBe($school->certificate_template_front_path);
});

test('a school model used by a draft certificate cannot be deleted or made incomplete', function (): void {
    [$course, $certificate] = universalFixture();
    app(CourseRecordWriter::class)->save($course, Certificate::class, ['status' => 'draft'], $certificate);
    foreach ([['layout_map' => []], ['template_front_path' => null, 'template_back_path' => null, 'layout_map' => []]] as $data) {
        expect(fn () => saveUniversalTemplate($course->school, $data))->toThrow(ValidationException::class, 'Há certificados usando');
    }
    expect($course->school->fresh()->certificate_layout_map)->toBe(universalMap());
});

test('the highest video entitlement wins and the curriculum follows course order while excluding drafts PDFs and unrelated lessons', function (): void {
    [$course, $certificate, $basic, $first, $lead] = universalFixture(curriculum: true);
    $first->forceFill(['created_at' => now()->subDays(5)])->save();
    $complete = Plan::factory()->for($course)->active()->create(['price_cents' => 1]);
    $upgrade = Enrollment::factory()->for($course)->for($complete, 'plan')->for($lead)->create();
    $certificate->plans()->attach($complete, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $module = Module::factory()->for($course)->create(['type' => 'video', 'sort_order' => 2]);
    $earlyModule = Module::factory()->for($course)->create(['type' => 'video', 'sort_order' => 1]);
    $videos = [
        Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'title' => 'Última aula', 'module_id' => $module->id]),
        Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'title' => 'Primeiro módulo', 'module_id' => $earlyModule->id]),
        Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'title' => 'Sem módulo']),
    ];
    $excluded = [Content::factory()->for($course)->create(['type' => 'video']), Content::factory()->for($course)->create(['type' => 'pdf', 'status' => 'published'])];
    $pivot = ['school_id' => $course->school_id, 'course_id' => $course->id];
    foreach ([...$videos, ...$excluded] as $content) {
        $complete->contents()->attach($content, $pivot);
    }
    $basic->contents()->attach($videos[0], $pivot);
    Content::factory()->for($course)->freeVideo()->create(['title' => 'Não vinculada']);
    $complete->update(['status' => 'inactive']);

    $state = app(CertificateIssuer::class)->conference($lead, $course, $certificate);
    expect($state['enrollment']->id)->toBe($upgrade->id);
    expect($state['curriculum'])->toBe("Sem módulo\nPrimeiro módulo\nÚltima aula");
    $issued = app(CertificateIssuer::class)->issue($lead, $course, $certificate, $state['revision']);
    expect($issued->curriculum_snapshot)->toBe("Sem módulo\nPrimeiro módulo\nÚltima aula");
    expect($issued->course_certificate_title_snapshot)->toBe('Auxiliar Administrativo e Informática');
    expect($issued->hours_snapshot)->toBe(20)->and($issued->plan_id)->toBe($complete->id);
});

test('equal video entitlements use the oldest enrollment then the smallest id and exclude revoked rights', function (): void {
    [$course, $certificate, $plan, $first, $lead] = universalFixture();
    $other = Plan::factory()->for($course)->active()->create();
    $certificate->plans()->attach($other, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $second = Enrollment::factory()->for($course)->for($other, 'plan')->for($lead)->create(['created_at' => $first->created_at]);
    $issuer = app(CertificateIssuer::class);
    expect($issuer->reference($lead, $course, $certificate)->id)->toBe($first->id);
    $second->forceFill(['created_at' => now()->subDay()])->save();
    expect($issuer->reference($lead, $course, $certificate)->id)->toBe($second->id);
    $second->forceFill(['status' => 'revoked'])->save();
    expect($issuer->reference($lead, $course, $certificate)->id)->toBe($first->id);
});

test('manual curricula and empty mapped curricula respect the selected mode', function (): void {
    [$course, $certificate, , , $lead] = universalFixture(curriculum: true);
    $issuer = app(CertificateIssuer::class);
    expect(fn () => $issuer->conference($lead, $course, $certificate))->toThrow(ValidationException::class, 'conteúdo programático');
    $writer = app(CourseRecordWriter::class);
    $certificate = $writer->save($course, Certificate::class, [
        'template_mode' => 'custom', 'issue_enabled' => false, 'template_front_path' => universalArt(), 'template_back_path' => universalArt(),
        'curriculum_text' => 'Conteúdo individual',
    ], $certificate);
    $certificate = $writer->save($course, Certificate::class, ['layout_map' => universalMap(true), 'issue_enabled' => true], $certificate);
    expect($issuer->conference($lead, $course, $certificate)['curriculum'])->toBe('Conteúdo individual');
    $certificate = $writer->save($course, Certificate::class, ['curriculum_text' => ' '], $certificate);
    expect(fn () => $issuer->conference($lead, $course, $certificate))->toThrow(ValidationException::class, 'conteúdo programático');
});

test('model title and curriculum changes invalidate conference revisions without changing finalized documents', function (): void {
    [$course, $certificate, $plan, , $lead] = universalFixture(curriculum: true);
    $video = Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'title' => 'Aula original']);
    $plan->contents()->attach($video, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $issuer = app(CertificateIssuer::class);
    $revision = $issuer->conference($lead, $course, $certificate)['revision'];
    $video->update(['title' => 'Aula atualizada']);
    expect(fn () => $issuer->issue($lead, $course, $certificate, $revision))->toThrow(ValidationException::class, 'conferência');
    $revision = $issuer->conference($lead, $course, $certificate)['revision'];
    saveUniversalTemplate($course->school, ['layout_map' => array_replace_recursive(universalMap(true), ['hours' => ['color' => '#000000']])]);
    expect(fn () => $issuer->issue($lead, $course, $certificate, $revision))->toThrow(ValidationException::class, 'conferência');
    $revision = $issuer->conference($lead, $course, $certificate)['revision'];
    $course->update(['certificate_title' => 'Nova formação']);
    expect(fn () => $issuer->issue($lead, $course, $certificate, $revision))->toThrow(ValidationException::class, 'conferência');
    $issued = $issuer->issue($lead, $course, $certificate, $issuer->conference($lead, $course, $certificate)['revision']);
    $bytes = app(CertificateMedia::class)->read($course, $issued->front_image_path, 'issued');
    $snapshot = $issued->fresh()->getRawOriginal();
    saveUniversalTemplate($course->school, ['layout_map' => array_replace_recursive(universalMap(true), ['student_name' => ['align' => 'left']])]);
    $video->update(['title' => 'Aula posterior']);
    $course->update(['certificate_title' => null]);
    expect($issued->fresh()->getRawOriginal())->toBe($snapshot);
    expect(app(CertificateMedia::class)->read($course, $issued->front_image_path, 'issued'))->toBe($bytes);
});

test('the course certificate name falls back for whitespace and stays independent from other titles', function (): void {
    [$course, $certificate, , , $lead] = universalFixture();
    expect($course->effectiveCertificateTitle())->toBe('Auxiliar Administrativo e Informática');
    $course->update(['certificate_title' => '   ']);
    expect($course->effectiveCertificateTitle())->toBe($course->title);
    $course->update(['certificate_title' => 'Gestão e Administração']);
    $issued = app(CertificateIssuer::class)->issue($lead, $course, $certificate, app(CertificateIssuer::class)->conference($lead, $course, $certificate)['revision']);
    expect($issued->course_title_snapshot)->toBe($course->title);
    expect($issued->course_certificate_title_snapshot)->toBe('Gestão e Administração');
    expect($issued->certificate_title_snapshot)->toBe('Certificação básica');
});

test('school template endpoints and management enforce school permissions and show a working shared editor', function (): void {
    [$course, $certificate, , , , $admin] = universalFixture();
    $school = $course->school;
    $url = route('preview.school-certificate.test', [$school, 'front']);
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    setAdminPanel();
    Livewire::test(ManageCertificateTemplate::class, ['record' => $school->id])
        ->assertSet('ready', true)->assertSee('Abrir prévia salva')->assertSee('Negrito')->assertSee('Conteúdo programático')
        ->fillForm(['layout_map' => array_replace_recursive(universalMap(), ['hours' => ['align' => 'right']])])
        ->call('save')->assertHasNoFormErrors()->assertNotified('Modelo pronto para uso');
    expect($school->fresh()->certificate_layout_map['hours']['align'])->toBe('right');
    Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('edit', $certificate)->assertTableActionDataSet(['template_mode' => 'school_default'])
        ->assertSchemaComponentVisible('school_template_preview', 'mountedActionSchema0')
        ->assertSchemaComponentHidden('curriculum_text', 'mountedActionSchema0');
    $outside = User::factory()->hasAttached(School::factory())->create();
    $this->actingAs($outside)->get($url)->assertNotFound();
    expect(fn () => saveUniversalTemplate($school, ['layout_map' => []]))->toThrow(AuthorizationException::class);
    Livewire::test(ManageCertificateTemplate::class, ['record' => $school->id])->assertNotFound();
});

test('model storage failure stops issuance and the cleanup command preserves referenced school artwork', function (): void {
    [$course, $certificate, , , $lead] = universalFixture();
    $disk = schoolMediaDisk($course);
    $path = $course->school->certificate_template_front_path;
    touch($disk->path($path), now()->subDays(2)->timestamp);
    $this->artisan('eduflow:prune-files', ['--no-interaction' => true])->assertSuccessful();
    $disk->assertExists($path);
    $issuer = app(CertificateIssuer::class);
    $revision = $issuer->conference($lead, $course, $certificate)['revision'];
    $disk->delete($path);
    expect(fn () => $issuer->issue($lead, $course, $certificate, $revision))->toThrow(MediaUnavailable::class);
    $this->assertDatabaseCount('issued_certificates', 0);
});

test('the renderer rejects invalid required fields and incompatible pages', function (string $field, mixed $value): void {
    $map = universalMap(true);
    if ($value === null) {
        unset($map[$field]);
    } else {
        $map[$field] = array_replace($map[$field], $value);
    }
    expect(fn () => app(CertificateRenderer::class)->validateMap($map, true, true, true))->toThrow(ValidationException::class);
})->with([
    'student' => ['student_name', null], 'name group' => ['course_certificate_title', null], 'hours' => ['hours', null],
    'QR' => ['qr_code', null], 'QR on back' => ['qr_code', ['page' => 'back']], 'curriculum on front' => ['curriculum', ['page' => 'front']],
    'missing height' => ['curriculum', ['height' => null]], 'unknown property' => ['student_name', ['html' => '<b>text</b>']],
]);

test('a changed school artwork requires review and stale administrative updates cannot overwrite the latest map', function (): void {
    [$course] = universalFixture();
    $school = $course->school;
    $settings = app(SchoolCertificateTemplateSettings::class);
    $revision = app(CertificateTemplateResolver::class)->school($school)->revision();
    expect(fn () => $settings->save($school, ['template_front_path' => universalArt()], $revision))
        ->toThrow(ValidationException::class, 'Confirme a revisão');
    saveUniversalTemplate($school, ['layout_map' => array_replace_recursive(universalMap(), ['hours' => ['align' => 'right']])]);
    expect(fn () => $settings->save($school, ['layout_map' => universalMap()], $revision))
        ->toThrow(ValidationException::class, 'modelo foi alterado');
    expect($school->fresh()->certificate_layout_map['hours']['align'])->toBe('right');
});

test('text fitting preserves complete accented names and wraps long curriculum words inside the configured box', function (): void {
    [$course, $certificate] = universalFixture(curriculum: true);
    $template = app(CertificateTemplateResolver::class)->resolve($certificate);
    $renderer = app(CertificateRenderer::class);
    $text = CertificateRenderer::EXAMPLE;
    $text['student_name'] = 'João Luiz de Araújo e Maria Aparecida Gonçalves de Albuquerque';
    $text['curriculum'] = str_repeat('Administração', 8)."\n".str_repeat('Aula com acentuação e conteúdo extenso. ', 15);
    $front = $renderer->render($course, $template, 'front', $text, preview: true);
    $back = $renderer->render($course, $template, 'back', $text, preview: true);
    expect(array_slice(getimagesizefromstring($front), 0, 2))->toBe([1000, 747]);
    $image = imagecrop(imagecreatefromstring($back), ['x' => 0, 'y' => 47, 'width' => 1000, 'height' => 700]);
    $outsideInk = false;
    for ($y = 70; $y < 699; $y++) {
        for ($x = 0; $x < 1000; $x++) {
            if (($x < 80 || $x >= 880 || $y >= 595) && (imagecolorat($image, $x, $y) & 0xFFFFFF) !== 0xFFFFFF) {
                $outsideInk = true;
                break 2;
            }
        }
    }
    expect($outsideInk)->toBeFalse();
    expect($back)->not->toBe($front);
});

test('unreadable curriculum overflow and cropped text or QR areas prevent a model from becoming ready', function (array $override, string $message): void {
    [$course] = universalFixture(curriculum: true);
    $map = array_replace_recursive(universalMap(true), $override);
    expect(fn () => saveUniversalTemplate($course->school, ['layout_map' => $map]))->toThrow(ValidationException::class, $message);
    expect($course->school->fresh()->certificate_layout_map)->toBe(universalMap(true));
})->with([
    'curriculum height' => [['curriculum' => ['height' => 0.001]], 'não cabe'],
    'out of bounds text' => [['student_name' => ['x' => 0.9]], 'inteiro dentro'],
    'out of bounds QR' => [['qr_code' => ['y' => 0.9]], 'QR Code inteiro'],
    'unreadable QR' => [['qr_code' => ['size' => 0.03]], 'Aumente o QR'],
]);

test('removing a back image with mapped fields cannot invalidate a referenced school model', function (): void {
    [$course] = universalFixture(curriculum: true);
    expect(fn () => saveUniversalTemplate($course->school, ['template_back_path' => null]))
        ->toThrow(ValidationException::class);
    expect($course->school->fresh()->certificate_template_back_path)->not->toBeNull();
});

test('mapped issue date changes require a new confirmation even when student dates are fixed', function (): void {
    [$course, $certificate, , , $lead] = universalFixture();
    $map = universalMap();
    $map['issue_date'] = array_replace($map['hours'], ['y' => 0.8]);
    saveUniversalTemplate($course->school, ['layout_map' => $map]);
    $issuer = app(CertificateIssuer::class);
    $issuer->save($lead, $course, $certificate, ['start_date' => '2026-12-01', 'completion_date' => '2026-12-10']);
    $revision = $issuer->conference($lead, $course, $certificate)['revision'];
    $this->travel(1)->days();
    expect(fn () => $issuer->issue($lead, $course, $certificate, $revision))
        ->toThrow(ValidationException::class, 'conferência');
    $this->assertDatabaseHas('issued_certificates', ['certificate_id' => $certificate->id, 'status' => 'draft']);
});

test('a student previews both inherited sides and issues the same school model through the existing flow', function (): void {
    [$course, $certificate, $plan, , $lead] = universalFixture(curriculum: true);
    $lead->forceFill(['email' => 'padrao@example.test'])->save();
    $video = Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'title' => 'Organização administrativa']);
    $plan->contents()->attach($video, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $this->post(route('student.login.submit', $course->school->slug), ['identifier' => $lead->email, 'password' => 'Inicial123456'])->assertRedirect();
    $params = ['studentSchool' => $course->school->slug, 'course' => $course->slug, 'certificate' => $certificate->id];
    $conference = $this->get(route('student.study.certificates.conference', $params))->assertOk()->assertSee('Verso');
    foreach (['front', 'back'] as $side) {
        $this->get(route('student.study.certificates.preview', $params + ['side' => $side]))->assertOk()->assertHeader('Content-Type', 'image/png');
    }
    $this->post(route('student.study.certificates.issue', $params), ['confirmed' => 1, 'revision' => $conference->viewData('revision')])->assertRedirect();
    $issued = IssuedCertificate::issued()->sole();
    expect($issued->back_image_path)->not->toBeNull();
    $this->get($issued->verificationUrl())->assertOk()->assertSee($lead->name);
});

test('rendering overflow gives the student school contact guidance and leaves the issuance retryable', function (): void {
    [$course, $certificate, $plan, , $lead] = universalFixture(curriculum: true);
    $lead->forceFill(['email' => 'extenso@example.test'])->save();
    $video = Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'title' => str_repeat('Administração ', 15)]);
    $plan->contents()->attach($video, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $template = $course->school->fresh()->certificate_layout_map;
    $template['curriculum']['height'] = 0.15;
    saveUniversalTemplate($course->school, ['layout_map' => $template]);
    $videos = Content::factory()->for($course)->count(60)->create(['type' => 'video', 'status' => 'published', 'title' => 'Formação administrativa aplicada ao atendimento e organização dos documentos']);
    foreach ($videos as $lesson) {
        $plan->contents()->attach($lesson, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    }
    $this->post(route('student.login.submit', $course->school->slug), ['identifier' => $lead->email, 'password' => 'Inicial123456'])->assertRedirect();
    $params = ['studentSchool' => $course->school->slug, 'course' => $course->slug, 'certificate' => $certificate->id];
    $conferenceUrl = route('student.study.certificates.conference', $params);
    $revision = $this->get($conferenceUrl)->assertOk()->viewData('revision');
    $this->from($conferenceUrl)->post(route('student.study.certificates.issue', $params), ['confirmed' => 1, 'revision' => $revision])
        ->assertSessionHasErrors(['certificate' => 'Não foi possível ajustar os dados ao certificado. Entre em contato com a escola para revisar o modelo.']);
    $this->assertDatabaseCount('issued_certificates', 0);
});

test('the personalized editor previews its preserved art while the saved certificate still uses the school default', function (): void {
    [$course, $certificate] = universalFixture();
    $writer = app(CourseRecordWriter::class);
    $certificate = $writer->save($course, Certificate::class, [
        'template_mode' => 'custom', 'issue_enabled' => false, 'template_front_path' => universalArt(),
    ], $certificate);
    $map = universalMap();
    $map['student_name']['align'] = 'right';
    $certificate = $writer->save($course, Certificate::class, ['layout_map' => $map], $certificate);
    $custom = app(CertificateRenderer::class)->preview($course, $certificate, 'front');
    $certificate = $writer->save($course, Certificate::class, ['template_mode' => 'school_default'], $certificate);

    $response = $this->get(route('preview.certificate.test', [$course, $certificate, 'front']))->assertOk();
    expect($response->getContent())->toBe($custom);
    expect($certificate->fresh()->template_mode)->toBe('school_default');
});

test('preview notices sit outside the artwork and preserve all four certificate corners', function (): void {
    [$course] = universalFixture();
    $art = imagecreatetruecolor(1000, 700);
    imagefill($art, 0, 0, imagecolorallocate($art, 255, 255, 255));
    imagefilledrectangle($art, 0, 0, 999, 29, imagecolorallocate($art, 0, 128, 0));
    imagefilledrectangle($art, 0, 670, 999, 699, imagecolorallocate($art, 0, 0, 255));
    ob_start();
    imagepng($art);
    $school = saveUniversalTemplate($course->school, [
        'template_front_path' => UploadedFile::fake()->createWithContent('bordas.png', ob_get_clean()),
        'reviewed_template' => true,
    ]);
    $renderer = app(CertificateRenderer::class);
    $template = app(CertificateTemplateResolver::class)->school($school);

    $preview = $renderer->render($course, $template, 'front', CertificateRenderer::EXAMPLE, preview: true);
    $final = $renderer->render($course, $template, 'front', CertificateRenderer::EXAMPLE, url: 'https://example.test/verificar/certificado');

    expect(array_slice(getimagesizefromstring($preview), 0, 2))->toBe([1000, 747])
        ->and(array_slice(getimagesizefromstring($final), 0, 2))->toBe([1000, 700]);
    $image = imagecreatefromstring($preview);
    foreach ([[0, 0], [999, 0], [0, 699], [999, 699]] as [$x, $y]) {
        expect(imagecolorat($image, $x, $y + 47) & 0xFFFFFF)->toBe(imagecolorat($art, $x, $y) & 0xFFFFFF);
    }
});
