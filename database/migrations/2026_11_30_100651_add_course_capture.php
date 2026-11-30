<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contents', function (Blueprint $table): void {
            $table->string('access_level', 16)->default('paid');
        });
        DB::table('contents')->where('is_free', true)->update(['access_level' => 'public']);
        DB::table('plans')->where('status', 'active')->where(function ($query): void {
            $query->whereNull('checkout_url')->orWhere('checkout_url', '')
                ->orWhereNull('delivery_info')->orWhere('delivery_info', '');
        })->update(['status' => 'inactive']);
        Schema::table('courses', function (Blueprint $table): void {
            $table->boolean('capture_enabled')->default(false);
            $table->string('offers_visibility', 16)->default('after_register');
            $table->json('conversion_texts')->nullable();
            $table->text('meta_access_token')->nullable();
        });
        Schema::table('schools', function (Blueprint $table): void {
            $table->boolean('tracking_notice_enabled')->default(false);
            $table->boolean('tracking_requires_consent')->default(false);
            $table->string('tracking_notice')->nullable();
            $table->string('tracking_button')->nullable();
            $table->text('meta_access_token')->nullable();
        });
        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('first_course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('name');
            $table->string('whatsapp_normalized', 16);
            $table->json('attribution')->nullable();
            $table->boolean('commercial_contact_allowed');
            $table->timestamp('consent_recorded_at');
            $table->string('notice_version');
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->unique(['school_id', 'whatsapp_normalized']);
            $table->index(['school_id', 'created_at']);
        });
        Schema::create('lead_course_interests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->json('attribution')->nullable();
            $table->timestamps();
            $table->unique(['lead_id', 'course_id']);
            $table->index(['school_id', 'course_id', 'created_at']);
        });
        Schema::create('lead_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('analytics_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->uuid('event_id');
            $table->string('event_type', 32);
            $table->string('session_hash', 64);
            $table->boolean('capture_eligible')->default(false);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('source')->nullable();
            $table->timestamp('created_at');
            $table->unique(['school_id', 'event_id']);
            $table->index(['school_id', 'course_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('leads')->exists() || DB::table('analytics_events')->exists() || DB::table('contents')->where('access_level', 'registered')->exists()) {
            throw new RuntimeException('A reversão descartaria dados de captação.');
        }

        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('lead_access_tokens');
        Schema::dropIfExists('lead_course_interests');
        Schema::dropIfExists('leads');
        Schema::table('schools', fn (Blueprint $table) => $table->dropColumn(['tracking_notice_enabled', 'tracking_requires_consent', 'tracking_notice', 'tracking_button', 'meta_access_token']));
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn(['capture_enabled', 'offers_visibility', 'conversion_texts', 'meta_access_token']));
        Schema::table('contents', fn (Blueprint $table) => $table->dropColumn('access_level'));
    }
};
