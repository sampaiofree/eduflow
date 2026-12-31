<?php

use App\Filament\Pages\PartnerSettings;
use App\Models\Content;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use App\Models\User;
use App\Services\LicensingOfferWriter;
use App\Services\PartnerCatalog;
use App\Services\PartnerSchoolDeletion;
use App\Services\SchoolCapabilities;
use App\Services\SchoolWallet;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true, 'eduflow.licensing.imports_enabled' => true]);
    setAdminPanel();
    $this->official = School::factory()->create(['licensing_producer_enabled' => true]);
    $this->root = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($this->root)->withSession(['school_context_id' => $this->official->id]);
    app(SchoolCapabilities::class)->registerOfficial($this->official, true);
    $this->partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($this->partner);
});

test('only a correct confirmation deletes the partner and its exclusive accounts', function (): void {
    $other = School::factory()->create();
    $shared = User::factory()->hasAttached([$this->partner, $other])->create();
    $admin = User::factory()->hasAttached($this->partner)->create();
    $this->root->schools()->attach($this->partner);
    $enrollment = Enrollment::factory()->for(Course::factory()->for($this->partner))->create();
    $lead = $enrollment->lead;
    $certificate = IssuedCertificate::factory()->create(['enrollment_id' => $enrollment->id]);
    $unrelated = Course::factory()->for($other)->create();
    DB::table('password_reset_tokens')->insert(['email' => $admin->email, 'token' => 'example']);
    DB::table('sessions')->insert(['id' => 'test', 'user_id' => $admin->id, 'payload' => 'test', 'last_activity' => 0]);

    $page = Livewire::withQueryParams(['section' => 'schools'])->test(PartnerSettings::class)
        ->mountAction('deleteSchool', ['id' => $this->partner->id])->assertActionMounted('deleteSchool');
    $code = $page->get('deletionCode');
    expect($code)->toMatch('/^[0-9]{6}$/');
    $page->assertMountedActionModalSee([$this->partner->name, '1 conta administrativa exclusiva', $code])
        ->fillForm(['code' => '000000'])->callMountedAction()->assertHasActionErrors(['code' => 'in']);
    $this->assertModelExists($this->partner);
    $this->assertModelExists($admin);

    $page->fillForm(['code' => $code])->callMountedAction()->assertHasNoActionErrors()
        ->assertNotified('Escola excluída definitivamente')->assertRedirect(PartnerSettings::getUrl(['section' => 'schools']));
    foreach ([$this->partner, $admin, $enrollment, $lead, $certificate] as $deleted) {
        $this->assertModelMissing($deleted);
    }
    foreach ([$this->root, $shared, $other, $unrelated, $this->official] as $preserved) {
        $this->assertModelExists($preserved);
    }
    expect($shared->schools()->sole()->is($other))->toBeTrue();
    $this->assertDatabaseMissing('sessions', ['user_id' => $admin->id]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);
    $this->assertDatabaseHas('licensing_audits', ['scope_school_id' => $this->official->id, 'action' => 'partner_deleted']);
});

test('removing a school with imports and credits preserves the source course and shared media', function (): void {
    $storage = fakeSchoolStorage(false);
    $settings = SchoolStorageSetting::factory()->for($this->official)->create();
    $disk = schoolMediaDisk($this->official);
    $logo = "schools/{$this->partner->id}/brand/logo.png";
    $disk->put($logo, 'test');
    $storage->track($settings, $logo, 4);
    $disk->put('official/shared-material/test.enc', 'shared');
    $source = Course::factory()->for($this->official)->create();
    $lesson = Content::factory()->for($source)->freeVideo()->create();
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    $catalog = app(PartnerCatalog::class);
    $catalog->publish($offer, 'available');
    app(SchoolWallet::class)->adjust($this->partner->id, 5, null, (string) Str::uuid(), 'Teste', 0);
    $admin = User::factory()->hasAttached($this->partner)->create();
    $this->actingAs($admin)->withSession(['school_context_id' => $this->partner->id]);
    $catalog->add($this->partner->id, $offer->id, $offer->refresh()->revision, false);
    $copy = $this->partner->courses()->sole();
    $imported = $copy->contents()->sole();
    $this->actingAs($this->root)->withSession(['school_context_id' => $this->official->id]);

    $page = Livewire::withQueryParams(['section' => 'schools', 'school' => $this->partner->id])->test(PartnerSettings::class)
        ->mountAction('deleteSchool', ['id' => $this->partner->id]);
    $page->fillForm(['code' => $page->get('deletionCode')])->callMountedAction()->assertNotified('Escola excluída definitivamente');

    $this->assertModelMissing($copy);
    $this->assertModelMissing($admin);
    $this->assertModelExists($source);
    $this->assertModelExists($lesson);
    $this->assertModelExists($offer);
    $this->assertDatabaseMissing('partner_revisions', ['content_id' => $imported->id]);
    $this->assertDatabaseMissing('school_credit_units', ['school_id' => $this->partner->id]);
    $disk->assertMissing($logo);
    $disk->assertExists('official/shared-material/test.enc');
});

test('an ordinary administrator cannot delete a school and the official school is protected', function (): void {
    $service = app(PartnerSchoolDeletion::class);
    $preview = $service->preview($this->partner);
    expect(fn () => $service->preview($this->official))->toThrow(AuthorizationException::class);
    $this->actingAs(User::factory()->hasAttached($this->partner)->create());
    $this->get(PartnerSettings::getUrl(['section' => 'schools']))->assertForbidden();
    expect(fn () => $service->delete($preview))->toThrow(AuthorizationException::class);
    $this->assertModelExists($this->official);
    $this->assertModelExists($this->partner);
});

test('changes to the exclusive administrator list invalidate the confirmation', function (): void {
    $page = Livewire::withQueryParams(['section' => 'schools'])->test(PartnerSettings::class)
        ->mountAction('deleteSchool', ['id' => $this->partner->id]);
    $admin = User::factory()->hasAttached($this->partner)->create();

    $page->fillForm(['code' => $page->get('deletionCode')])->callMountedAction()->assertNotified('Não foi possível excluir');
    $this->assertModelExists($this->partner);
    $this->assertModelExists($admin);
});

test('a deleted test school can register again with the same administrator email and address', function (): void {
    $this->app->instance('env', 'local');
    config(['eduflow.licensing.auto_confirm_registration' => true]);
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors();
    $input = ['name' => 'Ana', 'email' => 'teste@example.test', 'password' => 'SenhaSegura123', 'school_name' => 'Escola de Teste'];
    auth()->logout();
    $this->post(route('partner.store'), ['_token' => csrf_token()] + $input)->assertRedirect();
    $owner = auth()->user();
    $school = $owner->schools()->sole();

    $this->actingAs($this->root)->withSession(['school_context_id' => $this->official->id]);
    $page = Livewire::withQueryParams(['section' => 'schools'])->test(PartnerSettings::class)
        ->mountAction('deleteSchool', ['id' => $school->id]);
    $page->set('mountedActions.0.data.code', $page->get('deletionCode'))->callMountedAction()->assertHasNoActionErrors();
    $this->assertModelMissing($owner);
    $this->assertDatabaseMissing('partner_registrations', ['email' => $owner->email]);

    auth()->logout();
    $this->post(route('partner.store'), ['_token' => csrf_token()] + $input)->assertRedirect()->assertSessionHasNoErrors();
    expect(auth()->user()->schools()->sole()->slug)->toBe($school->slug);
    expect(auth()->id())->not->toBe($owner->id);
});

test('cancelling the confirmation keeps the school and its accounts intact', function (): void {
    $owner = User::factory()->hasAttached($this->partner)->create();

    Livewire::withQueryParams(['section' => 'schools'])->test(PartnerSettings::class)
        ->mountAction('deleteSchool', ['id' => $this->partner->id])->unmountAction();

    $this->assertModelExists($this->partner);
    $this->assertModelExists($owner);
});

test('a failed deletion rolls back the entire school without removing any media', function (): void {
    $storage = fakeSchoolStorage(false);
    $settings = SchoolStorageSetting::factory()->for($this->official)->create();
    $disk = schoolMediaDisk($this->official);
    $logo = "schools/{$this->partner->id}/brand/logo.png";
    $disk->put($logo, 'test');
    $storage->track($settings, $logo, 4);
    $owner = User::factory()->hasAttached($this->partner)->create();
    $course = Course::factory()->for($this->partner)->create();
    $other = Enrollment::factory()->create(['cancelled_by' => $owner->id]);

    $page = Livewire::withQueryParams(['section' => 'schools'])->test(PartnerSettings::class)
        ->mountAction('deleteSchool', ['id' => $this->partner->id]);
    $page->fillForm(['code' => $page->get('deletionCode')])->callMountedAction()->assertNotified('Não foi possível excluir a escola');

    $this->assertModelExists($owner);
    $this->assertModelExists($this->partner);
    $this->assertModelExists($course);
    $this->assertModelExists($other);
    $disk->assertExists($logo);
});

test('the deletion checks the superadmin role again at confirmation', function (): void {
    $service = app(PartnerSchoolDeletion::class);
    $preview = $service->preview($this->partner);
    User::factory()->create(['is_superadmin' => true]);
    User::findOrFail($this->root->id)->update(['is_superadmin' => false]);

    expect(fn () => $service->delete($preview))->toThrow(AuthorizationException::class);
    $this->assertModelExists($this->partner);
});
