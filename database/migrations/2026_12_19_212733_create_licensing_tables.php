<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->timestamp('first_enrolled_at')->nullable();
            $table->unique(['school_id', 'id'], 'courses_school_id_unique');
        });
        Schema::table('plans', fn (Blueprint $table) => $table->string('checkout_mode', 16)->default('external'));
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancellation_reason', 500)->nullable();
            $table->string('command_id', 64)->nullable();
            $table->unique(['school_id', 'command_id'], 'enrollment_command_unique');
            $table->unique(['school_id', 'id'], 'enrollments_school_id_unique');
        });
        Schema::create('licensing_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('producer_school_id')->constrained('schools')->restrictOnDelete();
            $table->unsignedBigInteger('source_course_id')->unique();
            $table->foreign(['producer_school_id', 'source_course_id'], 'lic_offer_source_fk')->references(['school_id', 'id'])->on('courses')->restrictOnDelete();
            $table->string('public_key', 64)->unique();
            $table->boolean('enabled')->default(false);
            $table->string('selection_mode', 16)->default('all');
            $table->string('headline');
            $table->text('summary')->nullable();
            $table->json('recovery_policy');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['producer_school_id', 'id'], 'lic_offer_school_unique');
        });
        Schema::create('licensing_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained('licensing_offers')->restrictOnDelete();
            $table->string('source_key', 64);
            $table->foreignId('content_id')->nullable()->constrained('contents')->nullOnDelete();
            $table->boolean('included')->default(true);
            $table->string('free_ceiling', 16)->default('paid');
            $table->string('revision', 64);
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->unique(['offer_id', 'source_key'], 'lic_item_source_unique');
        });
        Schema::create('licensing_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained('licensing_offers')->restrictOnDelete();
            $table->string('key', 64);
            $table->unsignedInteger('version')->default(1);
            $table->string('label');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('price_cents')->default(0);
            $table->boolean('is_free')->default(false);
            $table->unsignedInteger('validity_days')->nullable();
            $table->text('checkout_url')->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->unsignedTinyInteger('free_slot')->nullable()->virtualAs('CASE WHEN is_free = 1 AND enabled = 1 THEN 1 ELSE NULL END');
            $table->unique(['offer_id', 'free_slot'], 'lic_package_free_unique');
            $table->unique(['offer_id', 'key', 'version'], 'lic_package_version_unique');
            $table->unique(['offer_id', 'id'], 'lic_package_offer_unique');
            $table->timestamps();
        });
        Schema::table('payment_offer_mappings', function (Blueprint $table): void {
            $table->unsignedBigInteger('plan_id')->nullable()->change();
            $table->string('purpose', 16)->default('enrollment');
            $table->foreignId('licensing_package_id')->nullable()->constrained('licensing_packages')->restrictOnDelete();
        });
        Schema::create('licensing_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('producer_school_id')->constrained('schools')->restrictOnDelete();
            $table->string('integration_account_key', 64);
            $table->string('event_key', 64);
            $table->string('transaction_key', 64);
            $table->string('kind', 16);
            $table->char('fingerprint', 64);
            $table->timestamp('received_at');
            $table->string('state', 32);
            $table->string('reason', 255)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->unique(['producer_school_id', 'integration_account_key', 'event_key'], 'lic_event_unique');
        });
        Schema::create('licensing_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('producer_school_id')->constrained('schools')->restrictOnDelete();
            $table->string('integration_account_key', 64);
            $table->string('transaction_key', 64);
            $table->string('source', 16);
            $table->text('buyer_contact')->nullable();
            $table->string('claim_state', 32)->default('pending');
            $table->foreignId('target_school_id')->nullable()->constrained('schools')->restrictOnDelete();
            $table->foreignId('buyer_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['producer_school_id', 'integration_account_key', 'transaction_key'], 'lic_order_unique');
            $table->index(['producer_school_id', 'claim_state', 'created_at'], 'lic_order_state_idx');
        });
        Schema::create('licensing_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('licensing_orders')->restrictOnDelete();
            $table->string('item_key', 64);
            $table->foreignId('offer_id')->constrained('licensing_offers')->restrictOnDelete();
            $table->unsignedBigInteger('package_id');
            $table->foreign(['offer_id', 'package_id'], 'lic_order_package_fk')->references(['offer_id', 'id'])->on('licensing_packages')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->json('snapshot');
            $table->string('state', 32);
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reason', 255)->nullable();
            $table->unique(['order_id', 'item_key'], 'lic_order_item_unique');
        });
        Schema::create('licensing_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('licensing_orders')->restrictOnDelete();
            $table->char('token_digest', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('purpose', 16)->default('activation');
        });
        Schema::create('licensing_free_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained('licensing_offers')->restrictOnDelete();
            $table->string('document_kind', 8);
            $table->char('document_key', 64);
            $table->foreignId('order_item_id')->unique()->constrained('licensing_order_items')->restrictOnDelete();
            $table->timestamp('redeemed_at');
            $table->unique(['offer_id', 'document_kind', 'document_key'], 'lic_free_redemption_unique');
        });
        Schema::create('school_licenses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('offer_id');
            $table->foreignId('producer_school_id')->constrained('schools')->restrictOnDelete();
            $table->foreign(['producer_school_id', 'offer_id'], 'school_license_offer_fk')->references(['producer_school_id', 'id'])->on('licensing_offers')->restrictOnDelete();
            $table->foreignId('licensee_school_id')->constrained('schools')->restrictOnDelete();
            $table->string('state', 16)->default('active');
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['offer_id', 'licensee_school_id'], 'school_license_offer_unique');
            $table->unique(['licensee_school_id', 'id'], 'school_license_school_unique');
        });
        Schema::create('course_licenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('licensee_school_id')->constrained('schools')->restrictOnDelete();
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('school_license_id');
            $table->foreign(['licensee_school_id', 'course_id'], 'course_license_course_fk')->references(['school_id', 'id'])->on('courses')->restrictOnDelete();
            $table->foreign(['licensee_school_id', 'school_license_id'], 'course_license_license_fk')->references(['licensee_school_id', 'id'])->on('school_licenses')->restrictOnDelete();
            $table->timestamp('attached_at');
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unique(['course_id', 'school_license_id'], 'course_license_unique');
            $table->unique(['course_id', 'id'], 'course_license_course_unique');
        });
        Schema::create('licensing_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('licensee_school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->restrictOnDelete();
            $table->foreignId('school_license_id')->constrained('school_licenses')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('command_id', 64);
            $table->text('manifest');
            $table->unsignedInteger('source_storage_version')->nullable();
            $table->unsignedInteger('target_storage_version')->nullable();
            $table->string('state', 16);
            $table->string('failure_code', 64)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['licensee_school_id', 'command_id'], 'lic_import_command_unique');
        });
        Schema::create('licensed_contents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('course_license_id');
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->foreign(['course_id', 'course_license_id'], 'lic_content_link_fk')->references(['course_id', 'id'])->on('course_licenses')->restrictOnDelete();
            $table->foreignId('content_id')->unique()->constrained('contents')->cascadeOnDelete();
            $table->string('source_key', 64);
            $table->string('source_revision', 64);
            $table->string('free_ceiling', 16);
            $table->timestamp('imported_at');
            $table->unique(['course_id', 'course_license_id', 'source_key'], 'lic_content_source_unique');
        });
        Schema::create('licensing_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('license_id')->nullable()->constrained('school_licenses')->restrictOnDelete();
            $table->foreignId('scope_school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 64);
            $table->string('reason', 500)->nullable();
            $table->timestamp('moment');
            $table->string('correlation_key', 64)->nullable();
            $table->json('metadata')->nullable();
        });
        Schema::create('license_credit_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('license_id')->constrained('school_licenses')->restrictOnDelete();
            $table->foreignId('order_item_id')->unique()->constrained('licensing_order_items')->restrictOnDelete();
            $table->unsignedInteger('initial_quantity');
            $table->timestamp('activated_at');
            $table->timestamp('initial_expires_at')->nullable();
            $table->json('policy_snapshot');
            $table->boolean('is_free');
            $table->timestamp('reversed_at')->nullable();
            $table->index(['license_id', 'activated_at'], 'lic_lot_active_idx');
            $table->unique(['license_id', 'id'], 'lic_lot_license_unique');
        });
        Schema::create('license_credit_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('license_id')->constrained('school_licenses')->restrictOnDelete();
            $table->unsignedBigInteger('lot_id');
            $table->foreign(['license_id', 'lot_id'], 'lic_unit_lot_fk')->references(['license_id', 'id'])->on('license_credit_lots')->restrictOnDelete();
            $table->unsignedInteger('ordinal');
            $table->string('state', 16)->default('available');
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('frozen_seconds')->nullable();
            $table->unsignedInteger('recovery_count')->default(0);
            $table->unsignedBigInteger('current_use_id')->nullable();
            $table->unique(['lot_id', 'ordinal'], 'lic_unit_ordinal_unique');
            $table->unique(['license_id', 'id'], 'lic_unit_license_unique');
            $table->index(['license_id', 'state', 'expires_at', 'id'], 'lic_unit_consume_idx');
        });
        Schema::create('license_credit_uses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('license_id');
            $table->unsignedBigInteger('unit_id');
            $table->foreign(['school_id', 'enrollment_id'], 'lic_use_enrollment_fk')->references(['school_id', 'id'])->on('enrollments')->restrictOnDelete();
            $table->foreign(['school_id', 'license_id'], 'lic_use_license_fk')->references(['licensee_school_id', 'id'])->on('school_licenses')->restrictOnDelete();
            $table->foreign(['license_id', 'unit_id'], 'lic_use_unit_fk')->references(['license_id', 'id'])->on('license_credit_units')->restrictOnDelete();
            $table->timestamp('consumed_at');
            $table->timestamp('recovery_deadline');
            $table->string('outcome', 16)->default('consumed');
            $table->timestamp('recovered_at')->nullable();
            $table->string('reason', 255)->nullable();
            $table->unique(['enrollment_id', 'license_id'], 'lic_use_enrollment_unique');
        });
        Schema::create('license_credit_debts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('license_id')->constrained('school_licenses')->restrictOnDelete();
            $table->foreignId('reversed_unit_id')->unique()->constrained('license_credit_units')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->string('resolution', 16)->default('open');
            $table->foreignId('offset_unit_id')->nullable()->constrained('license_credit_units')->restrictOnDelete();
            $table->timestamp('settled_at')->nullable();
        });
        Schema::create('license_credit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('license_id')->constrained('school_licenses')->restrictOnDelete();
            $table->foreignId('lot_id')->constrained('license_credit_lots')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('license_credit_units')->restrictOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->restrictOnDelete();
            $table->string('operation_key', 100);
            $table->string('kind', 32);
            $table->integer('delta');
            $table->timestamp('occurred_at');
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reason', 255)->nullable();
            $table->string('correlation_id', 64)->nullable();
            $table->unique(['license_id', 'operation_key'], 'lic_entry_operation_unique');
            $table->index(['license_id', 'occurred_at', 'id'], 'lic_entry_date_idx');
        });

        DB::table('courses')->whereNull('first_enrolled_at')->select('id')->chunkById(500, function ($courses): void {
            $first = DB::table('enrollments')->whereIn('course_id', $courses->pluck('id'))->groupBy('course_id')->selectRaw('course_id, MIN(created_at) AS first_at')->get();
            foreach ($first as $row) {
                DB::table('courses')->where('id', $row->course_id)->whereNull('first_enrolled_at')->update(['first_enrolled_at' => $row->first_at]);
            }
        });
    }

    public function down(): void
    {
        if (DB::table('licensing_offers')->exists() || DB::table('school_licenses')->exists() || DB::table('licensing_orders')->exists()) {
            throw new RuntimeException('Preserve o histórico de licenciamento e aplique uma migration corretiva.');
        }
        Schema::table('payment_offer_mappings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('licensing_package_id');
            $table->dropColumn('purpose');
            $table->unsignedBigInteger('plan_id')->nullable(false)->change();
        });
        foreach (['license_credit_entries', 'license_credit_debts', 'license_credit_uses', 'license_credit_units', 'license_credit_lots', 'licensing_audits', 'licensed_contents', 'licensing_imports', 'course_licenses', 'school_licenses', 'licensing_free_redemptions', 'licensing_claims', 'licensing_order_items', 'licensing_orders', 'licensing_events', 'licensing_packages', 'licensing_items', 'licensing_offers'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->dropUnique('enrollment_command_unique');
            $table->dropUnique('enrollments_school_id_unique');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancellation_reason', 'command_id']);
        });
        Schema::table('courses', function (Blueprint $table): void {
            $table->dropUnique('courses_school_id_unique');
            $table->dropColumn('first_enrolled_at');
        });
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('checkout_mode'));
    }
};
