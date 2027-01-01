<?php

use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ImportContents;
use App\Filament\Resources\Courses\RelationManagers\PdfsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\ContentImport;
use Dom\HTMLDocument;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Livewire\Livewire;

test('guests are directed to the administrative login', function (): void {
    $this->get('/admin/courses')->assertRedirect('/admin/login');
    $this->get('/admin/login')->assertOk();
});
test('an administrator can only see and select authorized schools', function (): void {
    $user = User::factory()->create();
    $school = School::factory()->create();
    $other = School::factory()->create();
    $user->schools()->attach($school);
    $this->actingAs($user);
    $this->get('/admin/schools')->assertOk()->assertSee($school->name)->assertDontSee($other->name);
    $this->post(route('admin.context'), ['school_id' => $other->id])->assertNotFound();
    $this->post(route('admin.context'), ['school_id' => $school->id])->assertRedirect('/admin/courses');
});

test('the top bar shows a single authorized school as plain text', function (): void {
    $school = School::factory()->create(['name' => 'Escola Horizonte']);
    School::factory()->create();
    $user = User::factory()->hasAttached($school)->create();

    $response = $this->actingAs($user)->get('/admin')->assertOk();

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    expect($document->querySelector('#school-context'))->toBeNull();
    expect(trim($document->querySelector('.admin-school-context')->textContent))->toBe($school->name);
});

test('the top bar offers only authorized schools and reflects a switch', function (): void {
    [$first, $second] = School::factory()->count(2)->create();
    School::factory()->create();
    $user = User::factory()->hasAttached([$first, $second])->create();

    $this->actingAs($user)->post(route('admin.context'), ['school_id' => $second->id])->assertRedirect('/admin/courses');
    $response = $this->get('/admin')->assertOk();

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $selector = $document->querySelector('#school-context');
    expect($selector->querySelectorAll('option[value]:not([value=""])')->length)->toBe(2);
    expect($selector->querySelector('option[value="'.$first->id.'"]')->textContent)->toBe($first->name);
    expect($selector->querySelector('option[selected]')->textContent)->toBe($second->name);
});

test('school settings appear once in the sidebar for the selected school', function (string $page): void {
    [$firstSchool, $secondSchool] = School::factory()->count(2)->create();
    $user = User::factory()->hasAttached([$firstSchool, $secondSchool])->create();
    $schoolsUrl = route('filament.admin.resources.schools.index');
    $activeUrl = route('filament.admin.resources.schools.'.$page, $secondSchool);

    $response = $this->actingAs($user)->withSession(['school_context_id' => $secondSchool->id])
        ->get($activeUrl)->assertOk();

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $schoolsLink = $document->querySelector('.fi-sidebar-nav a[href="'.$schoolsUrl.'"]');
    $settingsGroup = $document->querySelector('.fi-sidebar-nav [data-group-label="Configurações da escola"]');
    expect($schoolsLink?->hasAttribute('aria-current'))->toBeFalse();
    expect($settingsGroup?->classList->contains('fi-active'))->toBeTrue()
        ->and($settingsGroup->classList->contains('fi-collapsible'))->toBeTrue();
    expect($document->querySelector('.fi-page-has-sub-navigation'))->toBeNull();

    foreach (['edit' => 'Dados da escola', 'storage' => 'Armazenamento', 'integrations' => 'Integrações'] as $destination => $label) {
        $url = route('filament.admin.resources.schools.'.$destination, $secondSchool);
        $otherUrl = route('filament.admin.resources.schools.'.$destination, $firstSchool);
        $link = $settingsGroup->querySelector('a[href="'.$url.'"]');

        expect(trim($link?->textContent ?? ''))->toBe($label)
            ->and($link->getAttribute('aria-current'))->toBe($destination === $page ? 'page' : null)
            ->and($document->querySelectorAll('.fi-sidebar-nav a[href="'.$url.'"]')->length)->toBe(1)
            ->and($document->querySelector('.fi-sidebar-nav a[href="'.$otherUrl.'"]'))->toBeNull();
    }
})->with(['edit', 'storage', 'integrations']);

test('school settings are hidden until a school is selected', function (): void {
    $schools = School::factory()->count(2)->create();
    $user = User::factory()->hasAttached($schools)->create();

    $this->actingAs($user)->get(route('filament.admin.resources.schools.index'))
        ->assertOk()->assertDontSeeText('Configurações da escola');
});

test('a school admin cannot open user management or edit another school course', function (): void {
    $user = User::factory()->create();
    $school = School::factory()->create();
    $user->schools()->attach($school);
    $other = Course::factory()->create();
    $this->actingAs($user);
    $this->get('/admin/users')->assertForbidden();
    $this->get('/admin/courses/'.$other->id.'/edit')->assertNotFound();
});
test('the dashboard and editor render their operational controls', function (): void {
    [$course] = managedCourse();
    $this->get('/admin')->assertOk()->assertSee('Cursos da escola');
    $this->get('/admin/courses/'.$course->id.'/edit')
        ->assertOk()
        ->assertSee('Publicar')
        ->assertSee('Duplicar')
        ->assertSeeInOrder(['Dados do curso', 'Apostilas', 'Videoaulas', 'Planos', 'Nome do curso']);
});
test('the course sidebar replaces school navigation and links to the current course sections', function (): void {
    $course = Course::factory()->create();
    $user = User::factory()->hasAttached($course->school)->create();
    $editor = route('filament.admin.resources.courses.edit', $course);

    $response = $this->actingAs($user)->get($editor)->assertOk();

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $sidebar = $document->querySelector('.fi-sidebar-nav');
    expect(trim($sidebar->querySelector('.fi-sidebar-group-label')?->textContent ?? ''))->toBe($course->title);
    $links = [];
    foreach ($sidebar->querySelectorAll('a') as $link) {
        $links[trim($link->textContent)] = $link->getAttribute('href');
    }
    expect($links)->toBe([
        'Voltar aos cursos' => route('filament.admin.resources.courses.index'),
        'Dados do curso' => $editor,
        'Apostilas' => $editor.'?relation=0',
        'Videoaulas' => $editor.'?relation=1',
        'Planos' => $editor.'?relation=2',
    ]);
    expect(trim($sidebar->querySelector('a[aria-current="page"]')->textContent))->toBe('Dados do curso');
    expect($document->querySelector('main .fi-tabs'))->toBeNull();
});

test('the course publication modal renders separate confirmation and loading messages', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->mountAction('publish')
        ->assertMountedActionModalSeeHtml([
            '<span wire:loading.remove wire:target="callMountedAction">',
            '<span wire:loading wire:target="callMountedAction">',
        ]);
});

test('renaming a course refreshes its sidebar title', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['title' => 'Gestão de projetos'])->call('save')
        ->assertHasNoFormErrors()->assertDispatched('refresh-sidebar');

    expect($course->refresh()->title)->toBe('Gestão de projetos');
});

test('course section links open only the selected content and mark it in the sidebar', function (int $relation, string $label, string $manager): void {
    [$course] = managedCourse();

    $response = $this->get(route('filament.admin.resources.courses.edit', ['record' => $course, 'relation' => $relation]))
        ->assertOk()->assertSeeLivewire($manager)->assertDontSeeText('Nome do curso');

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    expect(trim($document->querySelector('.fi-sidebar-nav a[aria-current="page"]')->textContent))->toBe($label);
    expect($document->querySelector('main .fi-tabs'))->toBeNull();
})->with([
    'materials' => [0, 'Apostilas', PdfsRelationManager::class],
    'videos' => [1, 'Videoaulas', VideosRelationManager::class],
    'plans' => [2, 'Planos', PlansRelationManager::class],
]);

test('the course sidebar keeps the parent section active in content editors', function (string $page, array $parameters, string $label): void {
    [$course] = managedCourse();

    $response = $this->get(route('filament.admin.resources.courses.'.$page, ['record' => $course, ...$parameters]))->assertOk();

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    expect(trim($document->querySelector('.fi-sidebar-nav a[aria-current="page"]')->textContent))->toBe($label);
})->with([
    'material editor' => ['material', [], 'Apostilas'],
    'material import' => ['import', ['type' => 'pdf'], 'Apostilas'],
    'video import' => ['import', ['type' => 'video'], 'Videoaulas'],
]);

test('a course can be created with only a name and slug', function (): void {
    $admin = User::factory()->create(['is_superadmin' => true]);
    $school = School::factory()->create();
    $this->actingAs($admin);
    setAdminPanel();
    Livewire::test(CreateCourse::class)->fillForm(['title' => 'Administração', 'slug' => 'administracao'])->call('create')->assertHasNoFormErrors();
    $this->assertDatabaseHas('courses', ['school_id' => $school->id, 'title' => 'Administração', 'status' => 'draft']);
});
test('a lesson can be created from a course relation manager', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->callTableAction(CreateAction::class, data: ['title' => 'Primeira aula', 'is_free' => false, 'status' => 'draft'])->assertHasNoTableActionErrors();
    $this->assertDatabaseHas('contents', ['course_id' => $course->id, 'school_id' => $course->school_id, 'type' => 'video', 'title' => 'Primeira aula', 'is_free' => false]);
});
test('plan editing converts reais into integer cents and saves external link', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->callTableAction(CreateAction::class, data: ['name' => 'Profissional', 'price_cents' => '49,90', 'status' => 'active', 'checkout_url' => 'https://checkout.example.test/profissional', 'delivery_info' => 'Entrega externa', 'button_text' => 'Escolher plano', 'highlight_text' => 'Recomendado', 'benefits' => [], 'certificate_hours' => null])->assertHasNoTableActionErrors();
    $this->assertDatabaseHas('plans', ['course_id' => $course->id, 'price_cents' => 4990, 'status' => 'active']);
});
test('the plans table shows certificate hours and distinguishes plans without a certificate', function (): void {
    [$course] = managedCourse();
    $paid = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'certificate_hours' => 80]);
    $basic = Plan::factory()->for($course)->active()->create(['name' => 'Básico']);
    setAdminPanel();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->assertOk()->assertCanSeeTableRecords([$paid, $basic])
        ->assertSee('80h')->assertSee('Sem certificado');
});

test('the plan editor replaces the recommendation and CTA controls in the table', function (): void {
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $other = Plan::factory()->for($course)->active()->create();
    $course->update(['recommended_plan_id' => $other->id, 'bar_plan_id' => $plan->id]);
    setAdminPanel();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->assertTableActionDoesNotExist('recommend', record: $plan)
        ->assertTableActionDoesNotExist('bar', record: $plan)
        ->assertTableColumnDoesNotExist('recommended')
        ->assertTableColumnDoesNotExist('bar')
        ->mountTableAction(EditAction::class, $plan)
        ->assertSchemaComponentVisible('is_recommended', 'mountedActionSchema0')
        ->assertSchemaComponentVisible('use_in_bar', 'mountedActionSchema0')
        ->assertTableActionDataSet(['is_recommended' => false, 'use_in_bar' => true])
        ->setTableActionData(['is_recommended' => true, 'use_in_bar' => false])
        ->callMountedTableAction()->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'recommended_plan_id' => $plan->id, 'bar_plan_id' => null]);
});

test('choosing a CTA in the plan editor preserves the recommendation for another plan', function (): void {
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $other = Plan::factory()->for($course)->active()->create();
    $course->update(['recommended_plan_id' => $other->id, 'bar_plan_id' => $other->id]);
    setAdminPanel();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction(EditAction::class, $plan, data: ['use_in_bar' => true])
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'recommended_plan_id' => $other->id, 'bar_plan_id' => $plan->id]);
});

test('deactivating a plan in the editor clears its recommendation and CTA', function (): void {
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $course->update(['recommended_plan_id' => $plan->id, 'bar_plan_id' => $plan->id]);
    setAdminPanel();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction(EditAction::class, $plan)
        ->setTableActionData(['status' => 'inactive'])
        ->assertSchemaComponentHidden('is_recommended', 'mountedActionSchema0')
        ->assertSchemaComponentHidden('use_in_bar', 'mountedActionSchema0')
        ->callMountedTableAction()->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'recommended_plan_id' => null, 'bar_plan_id' => null]);
});

test('the plans form saves the hours without requesting certificate files', function (): void {
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    setAdminPanel();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction(EditAction::class, $plan)
        ->assertTableActionDataSet(['certificate_hours' => null])
        ->setTableActionData(['certificate_hours' => 120])->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'certificate_hours' => 120]);
});

test('an empty certificate field removes certification for future enrollments', function (): void {
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    setAdminPanel();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction(EditAction::class, $plan, data: ['certificate_hours' => null])
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'certificate_hours' => null]);
});

test('the plans form rejects invalid hours without changing the current offer', function (string $hours): void {
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    setAdminPanel();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction(EditAction::class, $plan, data: ['certificate_hours' => $hours])
        ->assertHasTableActionErrors(['certificate_hours']);

    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'certificate_hours' => 40]);
})->with(['zero' => '0', 'fraction' => '1.5', 'too large' => '100001']);
test('the import screen previews before writing and confirms the batch', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::test(ImportContents::class, ['record' => $course->id])->set('text', "Introdução\n# Fundamentos\nComunicação")->call('analyse')->assertHasNoErrors()->assertSet('analysed', true)->assertSee('Revise 2 conteúdos')->call('confirm')->assertHasNoErrors();
    expect($course->contents()->count())->toBe(2);
    expect($course->modules()->count())->toBe(1);
});

test('AI instructions download in Markdown without changing the import form', function (string $type, string $filename, int $itemCount): void {
    [$course] = managedCourse();
    setAdminPanel();
    config(['eduflow.import_max_items' => 7]);
    $page = Livewire::withQueryParams(['type' => $type])->test(ImportContents::class, ['record' => $course->id])
        ->assertSee('Instruções para IA')
        ->set('text', "Introdução\n# Fundamentos\nComunicação");
    $token = $page->get('token');

    $page->call('downloadInstructions')
        ->assertFileDownloaded($filename, contentType: 'text/markdown; charset=UTF-8')
        ->assertSet('text', "Introdução\n# Fundamentos\nComunicação")
        ->assertSet('analysed', false)
        ->assertSet('token', $token);

    $markdown = base64_decode($page->effects['download']['content']);
    expect($markdown)->toContain('# Instruções para IA', 'até 7 itens', '## Exemplo de entrada desorganizada', '## Saída esperada')
        ->not->toContain('<div', '<p>');
    if ($type === 'video') {
        expect($markdown)->toContain('Título | URL', 'Após cadastro');
    } else {
        expect($markdown)->toContain('títulos, módulos e descrições opcionais')->not->toContain('youtu.be');
    }
    preg_match('/## Saída esperada\s+```text\R(.*?)\R```/s', $markdown, $matches);
    expect($matches)->toHaveCount(2);
    $preview = app(ContentImport::class)->preview($course, $type, $matches[1]);
    expect($preview['errors'])->toBeEmpty();
    expect($preview['rows'])->toHaveCount($itemCount);
    expect($preview['rows'][1]['description'])->toBe($type === 'video' ? 'Conheça os conceitos básicos deste módulo.' : 'Material de apoio para revisar os conceitos.');

    $page->call('analyse')->assertHasNoErrors()->assertSee('Instruções para IA');
    $rows = $page->get('rows');
    $page->call('downloadInstructions')->assertFileDownloaded($filename)
        ->assertSet('rows', $rows)->assertSet('analysed', true)->assertSet('token', $token);
    expect($course->contents()->count())->toBe(0);
})->with([
    ['video', 'instrucoes-ia-videoaulas.md', 4],
    ['pdf', 'instrucoes-ia-apostilas.md', 3],
]);

test('downloading AI instructions rechecks permission to edit the course', function (): void {
    [$course] = managedCourse();
    $user = User::factory()->create();
    $user->schools()->attach($course->school_id);
    $this->actingAs($user);
    setAdminPanel();
    $page = Livewire::test(ImportContents::class, ['record' => $course->id]);
    $user->schools()->detach($course->school_id);

    $page->call('downloadInstructions')->assertNotFound()->assertNoFileDownloaded();
});

test('video review keeps individual access and edited links when reordering lessons', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(ImportContents::class, ['record' => $course->id])
        ->set('text', "Sem vídeo\nPública | https://youtu.be/dQw4w9WgXcQ\nRestrita | https://youtu.be/dQw4w9WgXcQ")
        ->call('analyse')->assertHasNoErrors()
        ->set('rows.0.video_url', 'https://youtu.be/dQw4w9WgXcQ')->assertSet('rows.0.access_level', 'public')
        ->set('rows.0.video_url', '')->assertSet('rows.0.access_level', 'paid')
        ->set('rows.1.video_url', 'https://vimeo.com/123456')
        ->set('rows.2.access_level', 'registered')
        ->call('moveRow', 2, 'up')
        ->assertSet('rows.1.title', 'Restrita')->assertSet('rows.1.access_level', 'registered')
        ->call('confirm')->assertHasNoErrors();

    $contents = $course->contents()->orderBy('sort_order')->get();
    expect($contents->pluck('title')->all())->toBe(['Sem vídeo', 'Restrita', 'Pública']);
    expect($contents->pluck('access_level')->all())->toBe(['paid', 'registered', 'public']);
    expect($contents->pluck('video_url')->all())->toBe([null, 'https://youtu.be/dQw4w9WgXcQ', 'https://vimeo.com/123456']);
});

test('video review refuses a link changed to an unsupported URL before confirmation', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(ImportContents::class, ['record' => $course->id])
        ->set('text', 'Aula | https://youtu.be/dQw4w9WgXcQ')->call('analyse')
        ->set('rows.0.video_url', 'https://example.com/video')
        ->call('confirm')->assertHasErrors(['rows.0.video_url'])
        ->assertSee('Use uma URL HTTPS válida do YouTube ou Vimeo.');

    expect($course->contents()->count())->toBe(0);
});

test('descriptions can be reviewed edited and reordered before text import', function (string $type): void {
    [$course] = managedCourse();
    setAdminPanel();
    $title = $type === 'video' ? 'Introdução | https://youtu.be/dQw4w9WgXcQ' : 'Introdução';

    Livewire::withQueryParams(['type' => $type])->test(ImportContents::class, ['record' => $course->id])
        ->set('text', $title."\nDescrição: Conceitos básicos.\nExercícios")
        ->call('analyse')->assertHasNoErrors()->assertSee('Descrição (opcional)')
        ->assertSet('rows.0.description', 'Conceitos básicos.')
        ->set('rows.0.description', 'Descrição revisada.')
        ->set('rows.1.description', 'Descrição adicionada na revisão.')
        ->call('moveRow', 1, 'up')
        ->assertSet('rows.1.description', 'Descrição revisada.')
        ->call('confirm')->assertHasNoErrors();

    $contents = $course->contents()->orderBy('sort_order')->get();
    expect($contents->pluck('title')->all())->toBe(['Exercícios', 'Introdução']);
    expect($contents->pluck('description')->all())->toBe(['Descrição adicionada na revisão.', 'Descrição revisada.']);
})->with(['video', 'pdf']);

test('description length is validated again when edited in the import review', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(ImportContents::class, ['record' => $course->id])
        ->set('text', "Introdução\nDescrição: Conceitos básicos.")->call('analyse')
        ->set('rows.0.description', str_repeat('á', 10001))
        ->call('confirm')->assertHasErrors(['rows.0.description' => 'max'])
        ->set('rows.0.description', '')->call('confirm')->assertHasNoErrors();

    expect($course->contents()->count())->toBe(1);
    expect($course->contents()->first()->description)->toBeNull();
});
test('inactive administrative accounts lose access', function (): void {
    $user = User::factory()->create(['status' => 'inactive', 'is_superadmin' => true]);
    $this->actingAs($user);
    $this->get('/admin/courses')->assertForbidden();
});
