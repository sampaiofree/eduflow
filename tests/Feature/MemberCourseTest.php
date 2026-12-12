<?php

use App\Models\Content;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CourseAccess;
use App\Services\CourseDuplication;
use App\Services\CourseRecordWriter;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

function memberCourseFixture(): array
{
    fakeSchoolStorage();
    $course = Course::factory()->create(['status' => 'published']);
    $school = $course->school;
    $owned = Plan::factory()->active()->create(['course_id' => $course->id]);
    $other = Plan::factory()->active()->create(['course_id' => $course->id]);
    $lead = Lead::create(['school_id' => $school->id, 'name' => 'Maria', 'whatsapp_normalized' => '5527999999999', 'commercial_contact_allowed' => false]);
    $lead->forceFill(['email' => 'maria@example.test', 'password' => Hash::make('SenhaInicial123')])->save();
    $enrollment = Enrollment::factory()->create(['course_id' => $course->id, 'lead_id' => $lead->id, 'plan_id' => $owned->id]);
    $video = Content::factory()->create(['course_id' => $course->id, 'type' => 'video', 'status' => 'published', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
    $video->plans()->attach($owned, ['school_id' => $school->id, 'course_id' => $course->id]);

    return [$course, $school, $lead, $owned, $other, $enrollment, $video];
}

test('member study reuses the course while exposing embeds only to enrolled students', function (): void {
    [$course, $school, $lead, $owned, $other, $enrollment, $video] = memberCourseFixture();
    $params = ['studentSchool' => $school->slug, 'course' => $course->slug, 'tab' => 'aulas', 'content' => $video->id];
    $url = route('student.study.course', $params);
    $embed = 'youtube-nocookie.com/embed/dQw4w9WgXcQ';
    $this->get($url)->assertRedirect(route('student.login', $school->slug));
    $this->get(route('public.course', ['school' => $school->slug] + array_diff_key($params, ['studentSchool' => true])))
        ->assertDontSee($embed);
    $this->post(route('student.login.submit', $school->slug), ['identifier' => $lead->email, 'password' => 'SenhaInicial123']);
    $this->get($url)->assertOk()->assertSee($embed)->assertHeader('Cache-Control', 'no-store, private');
    $owned->update(['status' => 'inactive']);
    $this->get($url)->assertOk()->assertSee($embed);
    $plans = route('student.study.course', array_replace(array_diff_key($params, ['content' => true]), ['tab' => 'planos']));
    $this->get($plans)->assertOk()->assertSee('Adquirido')
        ->assertViewHas('planContentTotals', fn (array $totals): bool => $totals[$owned->id] === ['video' => 1, 'pdf' => 0])
        ->assertDontSee(route('public.checkout', ['school' => $school->slug, 'course' => $course->slug, 'plan' => $owned->id]));
    Enrollment::factory()->create(['course_id' => $course->id, 'lead_id' => $lead->id, 'plan_id' => $other->id]);
    $enrollment->forceFill(['status' => 'revoked'])->save();
    $this->get($url)->assertRedirect($plans)->assertDontSee($embed);
});

test('member lists hide paid content from other plans while keeping empty sections and upgrade offers', function (): void {
    [$course, $school, $lead, $owned, $other, , $video] = memberCourseFixture();
    $other->update(['price_cents' => 7990]);
    $video->update(['access_level' => 'paid']);
    $lockedVideo = Content::factory()->create(['course_id' => $course->id, 'type' => 'video', 'status' => 'published', 'access_level' => 'paid']);
    $lockedPdf = Content::factory()->create(['course_id' => $course->id, 'type' => 'pdf', 'status' => 'published', 'access_level' => 'paid']);
    foreach ([$lockedVideo, $lockedPdf] as $content) {
        $content->plans()->attach($other, ['school_id' => $school->id, 'course_id' => $course->id]);
    }
    $params = ['studentSchool' => $school->slug, 'course' => $course->slug];
    $this->post(route('student.login.submit', $school->slug), ['identifier' => $lead->email, 'password' => 'SenhaInicial123']);

    $this->get(route('student.study.course', $params + ['tab' => 'aulas']))
        ->assertOk()->assertSee($video->title)->assertDontSee($lockedVideo->title)->assertDontSee($lockedPdf->title)
        ->assertViewHas('contents', fn ($contents): bool => $contents->modelKeys() === [$video->id])
        ->assertSee('Nenhuma apostila disponível no seu plano');
    $this->get(route('student.study.course', $params + ['tab' => 'aulas', 'content' => $video->id]))
        ->assertOk()->assertDontSee($lockedVideo->title);
    $plansUrl = route('student.study.course', $params + ['tab' => 'planos']);
    $this->get(route('student.study.course', $params + ['tab' => 'aulas', 'content' => $lockedVideo->id]))->assertRedirect($plansUrl);
    $this->get($plansUrl)->assertOk()->assertSee($other->name)->assertSee('Adquirido')
        ->assertViewHas('planContentTotals', fn (array $totals): bool => $totals[$other->id] === ['video' => 1, 'pdf' => 1]);
});

test('paid workbook page variants recheck access in EduFlow even when R2 is configured as public', function (): void {
    [$course, $school, $lead, $owned, $other, $enrollment] = memberCourseFixture();
    $school->storageSetting()->update(['public_url' => 'https://media.example.test']);
    $pdf = Content::factory()->freeVisual()->create(['course_id' => $course->id]);
    $pdf->update(['access_level' => 'paid']);
    $pdf->plans()->attach($owned, ['school_id' => $school->id, 'course_id' => $course->id]);
    $page = $pdf->pages()->sole();
    $params = ['course' => $course->slug, 'content' => $pdf->id, 'page' => $page->id, 'v' => $pdf->file_version, 'tamanho' => 'leitura'];
    $protected = route('student.study.page', ['studentSchool' => $school->slug] + $params);
    $this->get($protected)->assertNotFound();
    $this->get(route('public.material.page', ['school' => $school->slug] + $params))->assertNotFound();
    $this->post(route('student.login.submit', $school->slug), ['identifier' => $lead->email, 'password' => 'SenhaInicial123']);
    $this->get($protected)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug, 'tab' => 'apostilas', 'content' => $pdf->id]))
        ->assertOk()->assertDontSee($page->image_path);
    $enrollment->forceFill(['status' => 'revoked'])->save();
    $this->get($protected)->assertNotFound();
});

test('content links are limited to the same course and remapped when duplicating', function (): void {
    [$course, $school, $lead, $owned, $other, $enrollment, $video] = memberCourseFixture();
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    $outside = Plan::factory()->create(['school_id' => $school->id, 'course_id' => Course::factory()->create(['school_id' => $school->id])->id]);
    $writer = app(CourseRecordWriter::class);
    expect(fn () => $writer->save($course, Content::class, ['plan_ids' => [$outside->id]], $video))->toThrow(ValidationException::class);
    $writer->save($course, Content::class, ['plan_ids' => [$other->id]], $video);
    $copy = app(CourseDuplication::class)->duplicate($course);
    $copyVideo = $copy->contents()->sole();
    expect($copyVideo->plans()->sole()->course_id)->toBe($copy->id)
        ->and($copyVideo->plans()->sole()->name)->toBe($other->name)
        ->and($copyVideo->video_url)->toBe($video->video_url);
});

test('temporary access requires a personal password before study while capture cookies and other schools cannot', function (): void {
    [$course, $school, $lead, $owned, $other, $enrollment, $video] = memberCourseFixture();
    $route = route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug, 'tab' => 'aulas', 'content' => $video->id]);
    $access = app(CourseAccess::class);
    $course->update(['capture_enabled' => true]);
    $registration = $access->register($course, ['name' => $lead->name, 'whatsapp' => '+'.$lead->whatsapp_normalized], []);
    $this->withCookie($access->cookieName($course), $registration['token'])
        ->get($route)->assertRedirect(route('student.login', $school->slug));
    $lead->forceFill(['must_change_password' => true, 'temporary_password_expires_at' => now()->addDay()])->save();
    $this->post(route('student.login.submit', $school->slug), ['identifier' => $lead->email, 'password' => 'SenhaInicial123'])
        ->assertRedirect(route('student.change', $school->slug));
    $this->get($route)->assertRedirect(route('student.change', $school->slug));
    $this->post(route('student.change', $school->slug), ['password' => '123456', 'password_confirmation' => '123456'])
        ->assertRedirect(route('student.courses', $school->slug));
    $this->get($route)->assertOk()->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ');

    $foreign = Enrollment::factory()->create()->lead;
    $foreign->forceFill(['email' => $lead->email, 'password' => Hash::make('OutraSenha123')])->save();
    $foreignSchool = School::findOrFail($foreign->school_id);
    $this->post(route('student.login.submit', $foreignSchool->slug), ['identifier' => $foreign->email, 'password' => 'OutraSenha123'])
        ->assertRedirect(route('student.courses', $foreignSchool->slug));
    $this->get($route)->assertRedirect(route('student.login', $school->slug));
});

test('member plan offers exclude cheaper and equally priced alternatives without changing the public catalog', function (): void {
    [$course, $school, $lead, $owned, $equal] = memberCourseFixture();
    $owned->update(['name' => 'Plano adquirido', 'price_cents' => 4900]);
    $equal->update(['name' => 'Alternativa de mesmo preço', 'price_cents' => 4900]);
    $cheaper = Plan::factory()->for($course)->active()->create(['name' => 'Plano econômico', 'price_cents' => 2900, 'sort_order' => 0]);
    $upgrade = Plan::factory()->for($course)->active()->create(['name' => 'Plano avançado', 'price_cents' => 7900, 'sort_order' => 3]);
    $premium = Plan::factory()->for($course)->active()->create(['name' => 'Plano completo', 'price_cents' => 9900, 'sort_order' => 2]);
    $this->post(route('student.login.submit', $school->slug), ['identifier' => $lead->email, 'password' => 'SenhaInicial123']);

    $response = $this->get(route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug, 'tab' => 'planos']));

    $response->assertOk()->assertSeeText([$owned->name, $upgrade->name, $premium->name])
        ->assertDontSeeText([$cheaper->name, $equal->name])
        ->assertViewHas('plans', fn ($plans): bool => $plans->modelKeys() === [$owned->id, $premium->id, $upgrade->id]);
    $this->get(route('public.course', ['school' => $school->slug, 'course' => $course->slug, 'tab' => 'planos']))
        ->assertOk()->assertSeeText([$owned->name, $equal->name, $cheaper->name, $upgrade->name, $premium->name]);
});

test('member offers use the most expensive active enrollment and preserve every acquired plan even when inactive', function (): void {
    [$course, $school, $lead, $owned, $higher] = memberCourseFixture();
    $owned->update(['price_cents' => 4900, 'status' => 'inactive']);
    $higher->update(['price_cents' => 7900]);
    Enrollment::factory()->for($course)->create(['lead_id' => $lead->id, 'plan_id' => $higher->id]);
    $intermediate = Plan::factory()->for($course)->active()->create(['price_cents' => 6900]);
    $upgrade = Plan::factory()->for($course)->active()->create(['price_cents' => 9900]);
    $revoked = Plan::factory()->for($course)->active()->create(['price_cents' => 14900]);
    Enrollment::factory()->for($course)->create(['lead_id' => $lead->id, 'plan_id' => $revoked->id, 'status' => 'revoked']);
    $this->post(route('student.login.submit', $school->slug), ['identifier' => $lead->email, 'password' => 'SenhaInicial123']);

    $response = $this->get(route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug, 'tab' => 'planos']));

    $response->assertOk()->assertSeeText([$owned->name, $higher->name, $upgrade->name, $revoked->name])
        ->assertDontSeeText($intermediate->name)
        ->assertViewHas('plans', fn ($plans): bool => $plans->modelKeys() === [$higher->id, $upgrade->id, $revoked->id, $owned->id]);
});

test('a student with the most expensive plan sees only their acquired plan', function (): void {
    [$course, $school, $lead, $owned, $equal] = memberCourseFixture();
    $owned->update(['price_cents' => 9900]);
    $equal->update(['price_cents' => 9900]);
    Plan::factory()->for($course)->active()->create(['price_cents' => 4900]);
    $this->post(route('student.login.submit', $school->slug), ['identifier' => $lead->email, 'password' => 'SenhaInicial123']);

    $response = $this->get(route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug, 'tab' => 'planos']));

    $response->assertOk()->assertSeeText($owned->name)->assertDontSeeText($equal->name)
        ->assertViewHas('plans', fn ($plans): bool => $plans->modelKeys() === [$owned->id]);
});
