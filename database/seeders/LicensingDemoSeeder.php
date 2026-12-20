<?php

namespace Database\Seeders;

use App\Jobs\CopyLicensedCourse;
use App\Models\Content;
use App\Models\Course;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\LicenseActivation;
use App\Services\LicenseImport;
use App\Services\SchoolCapabilities;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

class LicensingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || DB::connection()->getDatabaseName() !== 'eduflow_licensing_test') {
            throw new RuntimeException('Dados sintéticos permitidos exclusivamente no banco de teste dedicado.');
        }
        if (School::where('slug', 'produtora-demonstracao')->exists()) {
            return;
        }
        config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.imports_enabled' => true, 'eduflow.licensing.sales_enabled' => true]);
        Queue::fake([CopyLicensedCourse::class]);
        $producer = School::factory()->create(['name' => 'Produtora Demonstração', 'slug' => 'produtora-demonstracao', 'licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
        $licensee = School::factory()->create(['name' => 'Escola Demonstração', 'slug' => 'escola-demonstracao']);
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
        User::factory()->create(['is_superadmin' => true, 'name' => 'Produtor Teste', 'email' => 'produtor@example.test', 'password' => 'SyntheticPassword123']);
        $admin = User::factory()->hasAttached($licensee)->create(['name' => 'Licenciado Teste', 'email' => 'licenciado@example.test', 'password' => 'SyntheticPassword123']);
        $source = Course::factory()->for($producer)->create(['title' => 'Auxiliar Administrativo', 'slug' => 'auxiliar-administrativo', 'description' => 'Formação introdutória em rotinas administrativas e organização de documentos.']);
        Content::factory()->for($source)->freeVideo()->create(['title' => 'Introdução às rotinas administrativas']);
        Content::factory()->for($source)->freeVideo()->create(['title' => 'Organização de documentos', 'access_level' => 'paid']);
        $offer = LicensingOffer::factory()->create(['source_course_id' => $source->id, 'producer_school_id' => $producer->id, 'public_key' => 'demo-administrativo-2026', 'headline' => 'Auxiliar Administrativo com sua marca', 'summary' => 'Amplie o catálogo da sua escola com aulas de fundamentos administrativos.', 'enabled' => true]);
        $package = LicensingPackage::factory()->free()->create(['offer_id' => $offer->id, 'enabled' => true, 'published_at' => now()]);
        $activation = app(LicenseActivation::class);
        $buyer = $activation->contact(['name' => 'Licenciado Teste', 'email' => 'licenciado@example.test', 'phone' => '27999990000', 'document' => '52998224725'], true);
        $order = DB::table('licensing_orders')->insertGetId(['producer_school_id' => $producer->id, 'integration_account_key' => 'free', 'transaction_key' => 'synthetic-demo', 'source' => 'free', 'buyer_contact' => $activation->encrypt($buyer), 'claim_state' => 'verified', 'verified_at' => now(), 'target_school_id' => $licensee->id, 'buyer_user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
        $activation->addItem($order, 'free', $package);
        $activation->grantVerified($order);
        Auth::login($admin);
        session(['school_context_id' => $licensee->id]);
        $license = SchoolLicense::where('offer_id', $offer->id)->where('licensee_school_id', $licensee->id)->sole();
        $import = app(LicenseImport::class)->prepare($license, 'synthetic-demo-import');
        app(LicenseImport::class)->run($import);
        Auth::logout();
    }
}
