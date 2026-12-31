<?php

use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Models\Content;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('a school owner can enable and pause a public WhatsApp button independently of their personal phone', function (): void {
    $school = School::factory()->create();
    $owner = User::factory()->hasAttached($school)->create(['whatsapp' => '5511987654321', 'whatsapp_verified_at' => now()]);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $url = route('public.course', [$school->slug, $course->slug]);
    $this->actingAs($owner);
    setAdminPanel();

    $this->get($url)->assertOk()->assertDontSee('wa.me/')->assertDontSee('5511987654321');
    $settings = [
        'whatsapp' => '5511912345678',
        'whatsapp_button_enabled' => true,
        'whatsapp_button_pages' => ['apresentacao', 'planos'],
        'whatsapp_button_delay' => 17,
        'whatsapp_button_message' => "Olá & oi?\n<script>",
    ];
    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSchemaStateSet(['whatsapp' => null, 'whatsapp_button_enabled' => false])
        ->fillForm($settings)->call('save')->assertHasNoFormErrors();

    expect($school->refresh()->only(array_keys($settings)))->toBe($settings);
    expect($owner->fresh()->whatsapp)->toBe('5511987654321');
    $this->get($url)->assertOk()->assertSee('class="whatsapp-button"', false)
        ->assertSee('https://wa.me/5511912345678?text=Ol%C3%A1%20%26%20oi%3F%0A%3Cscript%3E')
        ->assertSee('animation-delay: 17s')->assertDontSee('5511987654321');
    $this->get(route('preview.course', [$course]))->assertOk()->assertDontSee('class="whatsapp-button"', false);

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSchemaStateSet($settings)->fillForm(['whatsapp_button_enabled' => false])
        ->call('save')->assertHasNoFormErrors();

    expect($school->refresh()->only(array_keys($settings)))->toBe([...$settings, 'whatsapp_button_enabled' => false]);
    $this->get($url)->assertOk()->assertDontSee('class="whatsapp-button"', false)->assertDontSee('Ol%C3%A1%20%26');
});

test('an owner cannot open another school’s WhatsApp settings', function (): void {
    $other = School::factory()->create(['whatsapp' => '5511912345678']);
    $this->actingAs(User::factory()->hasAttached(School::factory())->create());
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $other->id])->assertNotFound();
});

test('the school editor rejects an incomplete or invalid WhatsApp button', function (array $data, array $errors): void {
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->fillForm($data + [
            'whatsapp_button_enabled' => true, 'whatsapp' => '5511912345678',
            'whatsapp_button_pages' => ['planos'], 'whatsapp_button_delay' => 0,
        ])->call('save')->assertHasFormErrors($errors);

    expect($school->fresh()->whatsapp_button_enabled)->toBeFalse();
})->with([
    'missing number and pages' => [['whatsapp' => null, 'whatsapp_button_pages' => []], ['whatsapp', 'whatsapp_button_pages']],
    'invalid number' => [['whatsapp' => 'numero'], ['whatsapp']],
    'invalid page' => [['whatsapp_button_pages' => ['admin']], ['whatsapp_button_pages.0']],
    'negative delay' => [['whatsapp_button_delay' => -1], ['whatsapp_button_delay']],
    'fractional seconds' => [['whatsapp_button_delay' => '1.5'], ['whatsapp_button_delay']],
    'delay over five minutes' => [['whatsapp_button_delay' => 301], ['whatsapp_button_delay']],
    'long message' => [['whatsapp_button_message' => str_repeat('á', 501)], ['whatsapp_button_message']],
]);

test('school updates require an enabled button to have a contact and valid page selection', function (array $data): void {
    $school = School::factory()->create();

    expect(fn () => $school->update($data + [
        'whatsapp_button_enabled' => true, 'whatsapp' => '5511912345678', 'whatsapp_button_pages' => ['aulas'],
    ]))->toThrow(ValidationException::class);
    expect($school->fresh()->whatsapp_button_enabled)->toBeFalse();
})->with([
    'empty phone' => [['whatsapp' => null]],
    'empty selection' => [['whatsapp_button_pages' => []]],
    'invalid page' => [['whatsapp_button_pages' => ['admin']]],
    'repeated page' => [['whatsapp_button_pages' => ['aulas', 'aulas']]],
]);

test('the floating button respects offer page selections without replacing the existing support link', function (): void {
    fakeSchoolStorage();
    $school = School::factory()->create([
        'whatsapp' => '5511912345678', 'whatsapp_button_enabled' => true,
        'whatsapp_button_pages' => ['certificados'], 'whatsapp_button_message' => 'Ajuda',
    ]);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    $parameters = [$school->slug, $course->slug];

    $this->get(route('public.course', [...$parameters, 'certificados']))->assertOk()
        ->assertSee('https://wa.me/5511912345678?text=Ajuda');
    $url = route('public.course', [...$parameters, 'planos']);
    $this->get($url)->assertOk()->assertSee('https://wa.me/5511912345678')->assertDontSee('class="whatsapp-button"', false);

    $school->update(['whatsapp_button_pages' => ['planos']]);
    $this->get($url)->assertOk()->assertSee('https://wa.me/5511912345678?text=Ajuda');
});

test('the WhatsApp button follows local section navigation and public lesson pages only', function (): void {
    fakeSchoolStorage();
    $school = School::factory()->create([
        'whatsapp' => '5511912345678', 'whatsapp_button_enabled' => true, 'whatsapp_button_pages' => ['aulas'],
    ]);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $video = Content::factory()->for($course)->freeVideo()->create();
    Content::factory()->for($course)->freeVisual()->create();
    $parameters = [$school->slug, $course->slug];

    $response = $this->get(route('public.course', [...$parameters, 'apostilas']))->assertOk();
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('.whatsapp-button'))->toHaveCount(1);
    expect($document->querySelector('[data-list-tab="aulas"][hidden] .whatsapp-button')?->getAttribute('href'))
        ->toBe('https://wa.me/5511912345678');
    $this->get(route('public.course', [...$parameters, 'aulas', $video->id]))->assertOk()
        ->assertSee('class="whatsapp-button"', false)->assertSee('animation-delay: 0s');
    $this->get(route('public.course', $parameters))->assertOk()->assertDontSee('class="whatsapp-button"', false);

    $enrollment = Enrollment::factory()->for($course)->create();
    $enrollment->lead->forceFill(['email' => 'aluno@example.test', 'password' => Hash::make('SenhaInicial123')])->save();
    $this->post(route('student.login', $school->slug), [
        'identifier' => 'aluno@example.test', 'password' => 'SenhaInicial123',
    ])->assertRedirect(route('student.courses', $school->slug));
    $this->get(route('student.study.course', [...$parameters, 'aulas']))->assertOk()->assertDontSee('class="whatsapp-button"', false);
});
