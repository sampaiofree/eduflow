<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'schools' => ['partner_since'],
        'platform_settings' => ['partner_options'],
        'licensing_offers' => ['catalog_status', 'commercial_template'],
        'school_licenses' => ['restriction'],
        'plans' => ['suggested_upsell_id'],
        'certificates' => ['partner_review'],
        'enrollment_webhooks' => ['provider'],
        'payment_offer_mappings' => ['connection_id'],
        'contents' => ['external_material_url'],
    ];

    public function up(): void
    {
        Schema::table('schools', fn (Blueprint $table) => $table->timestamp('partner_since')->nullable());
        Schema::table('platform_settings', fn (Blueprint $table) => $table->json('partner_options')->nullable());
        Schema::table('licensing_offers', function (Blueprint $table): void {
            $table->string('catalog_status', 16)->nullable();
            $table->json('commercial_template')->nullable();
        });
        Schema::table('school_licenses', fn (Blueprint $table) => $table->string('restriction', 16)->nullable());
        Schema::table('plans', fn (Blueprint $table) => $table->unsignedBigInteger('suggested_upsell_id')->nullable());
        Schema::table('certificates', fn (Blueprint $table) => $table->string('partner_review', 64)->nullable());
        Schema::table('contents', fn (Blueprint $table) => $table->text('external_material_url')->nullable());
        Schema::table('enrollment_webhooks', fn (Blueprint $table) => $table->string('provider', 32)->nullable());
        Schema::table('payment_offer_mappings', fn (Blueprint $table) => $table->unsignedBigInteger('connection_id')->nullable());
        Schema::create('partner_registrations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email')->index();
            $table->string('name')->nullable();
            $table->string('school_name');
            $table->string('password_hash')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('school_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('invitation');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('school_credit_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->nullable()->unique()->constrained('licensing_order_items')->restrictOnDelete();
            $table->char('document_key', 64)->nullable()->unique();
            $table->string('command_id', 100)->unique();
            $table->unsignedInteger('quantity');
            $table->json('policy');
            $table->timestamp('created_at');
            $table->timestamp('reversed_at')->nullable();
        });
        Schema::create('school_credit_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('lot_id')->constrained('school_credit_lots')->restrictOnDelete();
            $table->string('state', 16);
            $table->unsignedInteger('recovery_count')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('offset_id')->nullable()->unique();
            $table->index(['school_id', 'state', 'expires_at']);
        });
        Schema::create('school_credit_uses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('license_id')->constrained('school_licenses')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('school_credit_units')->restrictOnDelete();
            $table->timestamp('deadline');
            $table->string('outcome', 16)->default('consumed');
            $table->unique(['enrollment_id', 'license_id']);
        });
        Schema::create('school_credit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('operation', 120)->unique();
            $table->string('kind', 32);
            $table->integer('delta');
            $table->json('details');
            $table->timestamp('created_at');
        });
        Schema::create('partner_media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('path')->unique();
            $table->string('purpose', 32);
            $table->unsignedBigInteger('bytes');
            $table->unsignedInteger('storage_version');
            $table->timestamp('created_at');
        });
        Schema::create('partner_revisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('content_id')->index();
            $table->string('source_key', 64);
            $table->string('revision', 64);
            $table->longText('snapshot');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        $tables = ['partner_revisions', 'partner_media', 'school_credit_entries', 'school_credit_uses', 'school_credit_units', 'school_credit_lots', 'partner_registrations'];
        foreach ($tables as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Preserve os registros do piloto. Pause as operações pelo painel.');
            }
        }
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (DB::table($table)->whereNotNull($column)->exists()) {
                    throw new RuntimeException('Preserve a configuração e os dados das escolas.');
                }
            }
        }
        foreach ($tables as $table) {
            Schema::drop($table);
        }
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($columns));
        }
    }
};
