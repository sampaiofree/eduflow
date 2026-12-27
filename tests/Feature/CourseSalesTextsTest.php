<?php

use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CourseFiles;
use App\Services\CourseRecordWriter;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

test('new courses start with editable recommended messages without enabling capture', function (): void {
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    setAdminPanel();

    Livewire::test(CreateCourse::class)
        ->assertSchemaStateSet(['conversion_texts.register' => 'Fazer cadastro grátis', 'bar_headline' => 'Escolha seu plano'])
        ->fillForm(['conversion_texts.register' => 'Outra frase'])
        ->callAction(TestAction::make('applyRecommendedTexts')->schemaComponent())
        ->assertHasNoActionErrors()
        ->assertSchemaStateSet(['conversion_texts.register' => 'Fazer cadastro grátis'])
        ->fillForm(['title' => 'Testes', 'slug' => 'testes', 'conversion_texts.plans' => 'Conhecer preços'])
        ->call('create')->assertHasNoFormErrors();

    $course = $school->courses()->sole();
    expect($course->capture_enabled)->toBeFalse()
        ->and($course->conversion_texts['plans'])->toBe('Conhecer preços')
        ->and($course->conversion_texts['submit'])->toBe('Concluir cadastro grátis')
        ->and($course->learning_title)->toBe('O que você vai aprender');
});

test('a school can review recommended texts before saving the course and only its own plans', function (): void {
    $school = School::factory()->create(['plan_purchase_notice' => 'Aviso da minha escola']);
    $this->actingAs(User::factory()->hasAttached($school)->create());
    $course = Course::factory()->for($school)->create([
        'bar_button_text' => 'Outro botão', 'conversion_texts' => ['title' => 'Título anterior'],
        'plan_page_title' => 'Meus planos', 'plan_page_description' => 'Detalhes antigos',
        'certificate_page_title' => 'Meus certificados', 'certificate_page_description' => 'Detalhes antigos',
        'commercial_bar_enabled' => false, 'learning_title' => 'Título antigo',
    ]);
    $plan = Plan::factory()->for($course)->active()->create(['button_text' => 'Original', 'highlight_text' => 'Oferta']);
    $inactive = Plan::factory()->for($course)->create(['button_text' => 'Original']);
    $other = Plan::factory()->for(Course::factory()->for($school))->create(['button_text' => 'Outro curso']);
    setAdminPanel();

    $editor = Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['presentation_description' => 'Descrição em edição'])
        ->callAction(TestAction::make('applyRecommendedTexts')->schemaComponent())
        ->assertHasNoActionErrors()
        ->assertSchemaStateSet(['conversion_texts.title' => 'Faça seu cadastro grátis', 'learning_title' => 'O que você vai aprender']);
    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'button_text' => 'Original']);
    $editor->fillForm(['conversion_texts.submit' => str_repeat('a', 49)])->call('save')
        ->assertHasFormErrors(['conversion_texts.submit' => 'max']);
    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'button_text' => 'Original']);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'plan_page_title' => 'Meus planos']);
    $editor->fillForm(['conversion_texts.submit' => 'Quero começar'])->call('save')->assertHasNoFormErrors();

    $course->refresh();
    expect($course->conversion_texts['submit'])->toBe('Quero começar')
        ->and($course->conversion_texts['bar'])->toBe('Cadastrar grátis')
        ->and($course->capture_enabled)->toBeFalse()
        ->and($course->commercial_bar_enabled)->toBeFalse()
        ->and($course->bar_button_text)->toBe('Ver planos')
        ->and($course->presentation_description)->toBe('Descrição em edição')
        ->and($course->planPageIntroduction())->toBe(['title' => 'Escolha o plano para você', 'description' => 'Aviso da minha escola'])
        ->and($course->certificatePageIntroduction())->toBe(['title' => 'Escolha o seu certificado', 'description' => 'Conheça as certificações incluídas nos planos.']);
    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'button_text' => 'Escolher plano', 'highlight_text' => 'Recomendado',
        'checkout_url' => $plan->checkout_url, 'price_cents' => $plan->price_cents, 'delivery_info' => $plan->delivery_info, 'status' => 'active']);
    $this->assertDatabaseHas('plans', ['id' => $inactive->id, 'button_text' => 'Escolher plano', 'status' => 'inactive']);
    $this->assertDatabaseHas('plans', ['id' => $other->id, 'button_text' => 'Outro curso']);

    $plan->refresh()->update(['button_text' => 'Personalizado de novo']);
    $editor->fillForm(['conversion_texts.title' => 'Novo cadastro'])->call('save')->assertHasNoFormErrors();
    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'button_text' => 'Personalizado de novo']);
    expect($course->fresh()->conversion_texts['title'])->toBe('Novo cadastro');
});

test('a different school cannot reset course and plan messages', function (): void {
    $plan = Plan::factory()->create(['button_text' => 'Original']);
    $this->actingAs(User::factory()->hasAttached(School::factory()->create())->create());

    expect(fn () => app(CourseRecordWriter::class)->updateCourse($plan->course, Course::RECOMMENDED_SALES_TEXTS, resetPlanTexts: true))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'button_text' => 'Original']);
});

test('the public presentation and certificate showcase honor the school buttons with or without capture', function (bool $capture): void {
    fakeSchoolStorage();
    $course = Course::factory()->create(['status' => 'published', 'capture_enabled' => $capture,
        'conversion_texts' => ['register' => 'Meu cadastro', 'plans' => 'Comparar opções', 'certificate' => 'Quero <este> plano']]);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $plan = Plan::factory()->for($course)->active()->create();
    $image = app(CourseFiles::class)->store(UploadedFile::fake()->image('certificado.png'), $course, 'certificates');
    $certificate = Certificate::factory()->for($course)->create(['status' => 'published', 'model_image_path' => $image, 'requirements' => 'Concluir.']);
    $plan->certificates()->attach($certificate, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $path = [$course->school->slug, $course->slug];

    $home = $this->get(route('public.course', $path))->assertOk()->assertSeeText('Comparar opções');
    if ($capture) {
        $home->assertSeeText('Meu cadastro');
    }
    $this->get(route('public.course', [...$path, 'certificados']))->assertOk()
        ->assertSee('Quero <este> plano')->assertDontSee('Quero <este> plano', false);
})->with([true, false]);
