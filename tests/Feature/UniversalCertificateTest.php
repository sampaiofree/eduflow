<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Filament\Resources\Schools\Pages\ManageCertificateTemplate;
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
use App\Services\CoursePublishing;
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
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 20]);
    $course->update(['status' => 'published', 'certificate_title' => 'Auxiliar Administrativo e Informática']);
    $enrollment = Enrollment::factory()->for($course)->for($plan)->create();
    $lead = $enrollment->lead;
    $lead->forceFill(['name' => 'Mariana Gonçalves de Araújo e Albuquerque', 'password' => Hash::make('Inicial123456')])->save();

    return [$course, $plan, $enrollment, $lead, $admin];
}

beforeEach(function (): void {
    $this->travelTo('2026-12-11 12:00:00');
    config(['app.url' => 'https://eduflow.example.test']);
});

test('a school can prepare a model but cannot publish even a course without certificates until the model is ready', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $cover = app(CourseFiles::class)->store(UploadedFile::fake()->image('capa.png'), $course, 'covers');
    $course->update(['cover_path' => $cover]);
    Plan::factory()->for($course)->active()->create();
    $resolver = app(CertificateTemplateResolver::class);
    $publisher = app(CoursePublishing::class);
    $school = saveUniversalTemplate($course->school, ['template_front_path' => universalArt(), 'reviewed_template' => true, 'layout_map' => []]);

    expect($resolver->configured($school))->toBeFalse();
    expect(fn () => $publisher->publish($course))->toThrow(ValidationException::class, 'modelo de certificado');
    expect($course->fresh()->status)->toBe('draft');

    $school = saveUniversalTemplate($school, ['layout_map' => universalMap()]);
    $publisher->publish($course);
    expect($course->fresh()->status)->toBe('published');
    expect($resolver->configured($school))->toBeTrue();
    expect(Crypt::decryptString(schoolMediaDisk($course)->get($school->certificate_template_front_path)))->toStartWith("\x89PNG");
    expect(fn () => saveUniversalTemplate($school, ['layout_map' => []]))->toThrow(ValidationException::class);
});

test('both original and copied courses use the current school layout without creating a second template', function (): void {
    [$course, , , $lead] = universalFixture();
    $copy = app(CourseDuplication::class)->duplicate($course);
    $copy->update(['status' => 'published']);
    $copiedPlan = $copy->plans()->sole();
    Enrollment::factory()->for($copy, 'course')->for($copiedPlan, 'plan')->for($lead)->create();
    $school = saveUniversalTemplate($course->school, ['layout_map' => array_replace_recursive(universalMap(), ['student_name' => ['align' => 'right']])]);

    $issuer = app(CertificateIssuer::class);
    foreach ([$course, $copy] as $record) {
        $state = $issuer->conference($lead, $record->fresh());
        expect($state['template']->layout_map['student_name']['align'])->toBe('right');
        expect($state['template']->template_front_path)->toBe($school->certificate_template_front_path);
        expect($state['enrollment']->certificate_hours)->toBe(20);
        $issuer->issue($lead, $record, $state['revision']);
    }
    expect($lead->issuedCertificates()->issued()->pluck('course_id')->all())->toEqualCanonicalizing([$course->id, $copy->id]);
});

test('a school model used by active enrollments cannot be deleted or made incomplete after archiving the course', function (): void {
    [$course] = universalFixture();
    $course->update(['status' => 'archived']);
    foreach ([['layout_map' => []], ['template_front_path' => null, 'template_back_path' => null, 'layout_map' => []]] as $data) {
        expect(fn () => saveUniversalTemplate($course->school, $data))->toThrow(ValidationException::class, 'Há cursos ou matrículas usando');
    }
    expect($course->school->fresh()->certificate_layout_map)->toBe(universalMap());
});

test('the highest frozen hours win regardless of lesson count and only the selected plans published videos appear in order', function (): void {
    [$course, $basic, $first, $lead] = universalFixture(curriculum: true);
    $first->forceFill(['created_at' => now()->subDays(5)])->save();
    $complete = Plan::factory()->for($course)->active()->create(['price_cents' => 1, 'certificate_hours' => 80]);
    $upgrade = Enrollment::factory()->for($course)->for($complete, 'plan')->for($lead)->create();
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
    $otherVideos = Content::factory()->for($course)->count(5)->create(['type' => 'video', 'status' => 'published']);
    $basic->contents()->attach($otherVideos->modelKeys(), $pivot);
    $basic->update(['certificate_hours' => 120]);
    Content::factory()->for($course)->freeVideo()->create(['title' => 'Não vinculada']);
    $complete->update(['status' => 'inactive', 'certificate_hours' => null]);

    $state = app(CertificateIssuer::class)->conference($lead, $course);
    expect($state['enrollment']->id)->toBe($upgrade->id);
    expect($state['curriculum'])->toBe("Sem módulo\nPrimeiro módulo\nÚltima aula");
    $issued = app(CertificateIssuer::class)->issue($lead, $course, $state['revision']);
    expect($issued->curriculum_snapshot)->toBe("Sem módulo\nPrimeiro módulo\nÚltima aula");
    expect($issued->course_certificate_title_snapshot)->toBe('Auxiliar Administrativo e Informática');
    expect($issued->hours_snapshot)->toBe(80)->and($issued->plan_id)->toBe($complete->id);
    expect($issued->enrollment_id)->toBe($upgrade->id);
});

test('equal frozen hours use the oldest enrollment then the smallest id and exclude revoked rights', function (): void {
    [$course, , $first, $lead] = universalFixture();
    $other = Plan::factory()->for($course)->active()->create(['certificate_hours' => 20]);
    $second = Enrollment::factory()->for($course)->for($other, 'plan')->for($lead)->create(['created_at' => $first->created_at]);
    $issuer = app(CertificateIssuer::class);
    expect($issuer->reference($lead, $course)->id)->toBe($first->id);
    $second->forceFill(['created_at' => now()->subDay()])->save();
    expect($issuer->reference($lead, $course)->id)->toBe($second->id);
    $second->forceFill(['status' => 'revoked'])->save();
    expect($issuer->reference($lead, $course)->id)->toBe($first->id);
});

test('a mapped curriculum requires a published video and never uses handouts as a fallback', function (): void {
    [$course, $plan, , $lead] = universalFixture(curriculum: true);
    $issuer = app(CertificateIssuer::class);
    $pivot = ['school_id' => $course->school_id, 'course_id' => $course->id];
    $plan->contents()->attach(Content::factory()->for($course)->create(['type' => 'pdf', 'status' => 'published']), $pivot);
    expect(fn () => $issuer->conference($lead, $course))->toThrow(ValidationException::class, 'conteúdo programático');

    $video = Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'title' => 'Aula de revisão']);
    $plan->contents()->attach($video, $pivot);
    expect($issuer->conference($lead, $course)['curriculum'])->toBe('Aula de revisão');
    $video->update(['status' => 'draft']);
    expect(fn () => $issuer->conference($lead, $course))->toThrow(ValidationException::class, 'conteúdo programático');
    $this->assertDatabaseCount('issued_certificates', 0);
});

test('model title and curriculum changes invalidate conference revisions without changing finalized documents', function (): void {
    [$course, $plan, , $lead] = universalFixture(curriculum: true);
    $video = Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'title' => 'Aula original']);
    $plan->contents()->attach($video, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $issuer = app(CertificateIssuer::class);
    $revision = $issuer->conference($lead, $course)['revision'];
    $video->update(['title' => 'Aula atualizada']);
    expect(fn () => $issuer->issue($lead, $course, $revision))->toThrow(ValidationException::class, 'conferência');
    $revision = $issuer->conference($lead, $course)['revision'];
    saveUniversalTemplate($course->school, ['layout_map' => array_replace_recursive(universalMap(true), ['hours' => ['color' => '#000000']])]);
    expect(fn () => $issuer->issue($lead, $course, $revision))->toThrow(ValidationException::class, 'conferência');
    $course->refresh();
    $revision = $issuer->conference($lead, $course)['revision'];
    $course->update(['certificate_title' => 'Nova formação']);
    expect(fn () => $issuer->issue($lead, $course, $revision))->toThrow(ValidationException::class, 'conferência');
    $issued = $issuer->issue($lead, $course, $issuer->conference($lead, $course)['revision']);
    $bytes = app(CertificateMedia::class)->read($course, $issued->front_image_path, 'issued');
    $snapshot = $issued->fresh()->getRawOriginal();
    saveUniversalTemplate($course->school, ['layout_map' => array_replace_recursive(universalMap(true), ['student_name' => ['align' => 'left']])]);
    $video->update(['title' => 'Aula posterior']);
    $course->update(['certificate_title' => null]);
    expect($issued->fresh()->getRawOriginal())->toBe($snapshot);
    expect(app(CertificateMedia::class)->read($course, $issued->front_image_path, 'issued'))->toBe($bytes);
});

test('the course certificate name falls back for whitespace and stays independent from other titles', function (): void {
    [$course, , , $lead] = universalFixture();
    expect($course->effectiveCertificateTitle())->toBe('Auxiliar Administrativo e Informática');
    $course->update(['certificate_title' => '   ']);
    expect($course->effectiveCertificateTitle())->toBe($course->title);
    $course->update(['certificate_title' => 'Gestão e Administração']);
    $issued = app(CertificateIssuer::class)->issue($lead, $course, app(CertificateIssuer::class)->conference($lead, $course)['revision']);
    expect($issued->course_title_snapshot)->toBe($course->title);
    expect($issued->course_certificate_title_snapshot)->toBe('Gestão e Administração');
    expect($issued->certificate_title_snapshot)->toBe('Gestão e Administração');
});

test('the editor guides a new school from the first image to the saved certificate preview', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $school = $course->school;
    $editor = Livewire::test(ManageCertificateTemplate::class, ['record' => $school->id])
        ->assertSet('ready', false)->assertSeeText('Comece pela imagem da frente')
        ->assertDontSeeText(['Abrir prévia salva', 'Excluir modelo', 'Ajustes avançados'])
        ->assertFormFieldHidden('reviewed_template')
        ->fillForm(['template_front_path' => [universalArt()]])
        ->assertFormFieldVisible('reviewed_template')
        ->call('save')->assertHasFormErrors(['reviewed_template']);
    expect($school->fresh()->certificate_template_front_path)->toBeNull();

    $editor->fillForm(['reviewed_template' => true])->call('save')->assertHasNoFormErrors()
        ->assertSet('ready', false)->assertNotified('Modelo salvo como rascunho')
        ->assertFormFieldHidden('reviewed_template')->assertSeeText(['Falta posicionar', 'Onde vão aparecer os dados?'])
        ->assertDontSeeText('Abrir prévia salva')
        ->fillForm(['layout_map' => universalMap()])->call('save')->assertHasNoFormErrors()
        ->assertSet('ready', true)->assertDispatched('certificate-saved')
        ->assertSeeText(['Personalizar modelo', 'Abrir prévia salva', 'Ajustes avançados'])
        ->assertSee(route('preview.school-certificate.test', [$school, 'front']))
        ->assertDontSee(route('preview.school-certificate.test', [$school, 'back']));
    expect($school->fresh()->certificate_layout_map)->toBe(universalMap());
});

test('a complete two-sided school certificate shows both previews and keeps image confirmation out of text edits', function (): void {
    [$course] = universalFixture(true);
    setAdminPanel();

    Livewire::test(ManageCertificateTemplate::class, ['record' => $course->school_id])
        ->assertSet('ready', true)->assertFormFieldHidden('reviewed_template')
        ->assertSee(route('preview.school-certificate.test', [$course->school, 'front']))
        ->assertSee(route('preview.school-certificate.test', [$course->school, 'back']))
        ->assertSeeTextInOrder(['Modelo pronto para uso', 'Personalizar modelo', 'Abrir prévia salva', 'Ajustes avançados']);
});

test('school template endpoints and management enforce school permissions and show a working shared editor', function (): void {
    [$course, $plan] = universalFixture();
    $school = $course->school;
    $url = route('preview.school-certificate.test', [$school, 'front']);
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    setAdminPanel();
    Livewire::test(ManageCertificateTemplate::class, ['record' => $school->id])
        ->assertSet('ready', true)->assertSee('Abrir prévia salva')->assertSee('Negrito')->assertSee('Conteúdo programático')
        ->fillForm(['layout_map' => array_replace_recursive(universalMap(), ['hours' => ['align' => 'right']])])
        ->call('save')->assertHasNoFormErrors()->assertNotified('Modelo pronto para uso');
    expect($school->fresh()->certificate_layout_map['hours']['align'])->toBe('right');
    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('edit', $plan)->assertTableActionDataSet(['certificate_hours' => 20])
        ->assertSchemaComponentVisible('certificate_hours', 'mountedActionSchema0');
    $outside = User::factory()->hasAttached(School::factory())->create();
    $this->actingAs($outside)->get($url)->assertNotFound();
    expect(fn () => saveUniversalTemplate($school, ['layout_map' => []]))->toThrow(AuthorizationException::class);
    Livewire::test(ManageCertificateTemplate::class, ['record' => $school->id])->assertNotFound();
});

test('model storage failure stops issuance and the cleanup command preserves referenced school artwork', function (): void {
    [$course, , , $lead] = universalFixture();
    $disk = schoolMediaDisk($course);
    $path = $course->school->certificate_template_front_path;
    touch($disk->path($path), now()->subDays(2)->timestamp);
    $this->artisan('eduflow:prune-files', ['--no-interaction' => true])->assertSuccessful();
    $disk->assertExists($path);
    $issuer = app(CertificateIssuer::class);
    $revision = $issuer->conference($lead, $course)['revision'];
    $disk->delete($path);
    expect(fn () => $issuer->issue($lead, $course, $revision))->toThrow(MediaUnavailable::class);
    $this->assertDatabaseCount('issued_certificates', 0);
});

test('the renderer rejects invalid required fields and incompatible pages', function (string $field, mixed $value): void {
    $map = universalMap(true);
    if ($value === null) {
        unset($map[$field]);
    } else {
        $map[$field] = array_replace($map[$field], $value);
    }
    expect(fn () => app(CertificateRenderer::class)->validateMap($map, true, true))->toThrow(ValidationException::class);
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
    [$course] = universalFixture(curriculum: true);
    $template = app(CertificateTemplateResolver::class)->school($course->school);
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
    [$course, , , $lead] = universalFixture();
    $map = universalMap();
    $map['issue_date'] = array_replace($map['hours'], ['y' => 0.8]);
    saveUniversalTemplate($course->school, ['layout_map' => $map]);
    $course->refresh();
    $issuer = app(CertificateIssuer::class);
    $issuer->save($lead, $course, ['start_date' => '2026-12-01', 'completion_date' => '2026-12-10']);
    $revision = $issuer->conference($lead, $course)['revision'];
    $this->travel(1)->days();
    expect(fn () => $issuer->issue($lead, $course, $revision))
        ->toThrow(ValidationException::class, 'conferência');
    $this->assertDatabaseHas('issued_certificates', ['course_id' => $course->id, 'lead_id' => $lead->id, 'status' => 'draft']);
});

test('a student previews both inherited sides and issues the same school model through the existing flow', function (): void {
    [$course, $plan, , $lead] = universalFixture(curriculum: true);
    $lead->forceFill(['email' => 'padrao@example.test'])->save();
    $video = Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'title' => 'Organização administrativa']);
    $plan->contents()->attach($video, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $this->post(route('student.login.submit', $course->school->slug), ['identifier' => $lead->email, 'password' => 'Inicial123456'])->assertRedirect();
    $params = ['studentSchool' => $course->school->slug, 'course' => $course->slug];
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
    [$course, $plan, , $lead] = universalFixture(curriculum: true);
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
    $params = ['studentSchool' => $course->school->slug, 'course' => $course->slug];
    $conferenceUrl = route('student.study.certificates.conference', $params);
    $revision = $this->get($conferenceUrl)->assertOk()->viewData('revision');
    $this->from($conferenceUrl)->post(route('student.study.certificates.issue', $params), ['confirmed' => 1, 'revision' => $revision])
        ->assertSessionHasErrors(['certificate' => 'Não foi possível ajustar os dados ao certificado. Entre em contato com a escola para revisar o modelo.']);
    $this->assertDatabaseCount('issued_certificates', 0);
});

test('only the school editor previews saved artwork and changes appear in the next student preview', function (): void {
    [$course, , , $lead] = universalFixture();
    $issuer = app(CertificateIssuer::class);
    $oldPreview = $issuer->studentPreview($lead, $course, 'front');
    $map = universalMap();
    $map['student_name']['align'] = 'right';
    $school = saveUniversalTemplate($course->school, ['layout_map' => $map]);
    $template = app(CertificateTemplateResolver::class)->school($school);
    $expected = app(CertificateRenderer::class)->preview($school, $template, 'front');

    $this->get(route('preview.school-certificate.test', [$school, 'front']))->assertOk()->assertContent($expected);
    expect($issuer->studentPreview($lead, $course->fresh(), 'front'))->not->toBe($oldPreview);
    $this->assertDatabaseCount('issued_certificates', 0);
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
