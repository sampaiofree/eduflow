<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->timestamp('consent_recorded_at')->nullable()->change();
            $table->string('notice_version')->nullable()->change();
            $table->timestamp('last_seen_at')->nullable()->change();
        });

        Schema::create('enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('active');
            $table->string('source', 64)->default('manual');
            $table->string('external_reference')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->json('delivery')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'source', 'external_reference']);
            $table->index(['school_id', 'lead_id', 'status', 'course_id'], 'enrollments_member_courses_index');
        });
    }

    public function down(): void
    {
        if (DB::table('enrollments')->exists() || DB::table('leads')->whereNull('consent_recorded_at')->orWhereNull('notice_version')->orWhereNull('last_seen_at')->exists()) {
            throw new RuntimeException('Existem matrículas ou contatos sem dados de captação. Preserve esses dados antes de reverter a migration.');
        }
        Schema::dropIfExists('enrollments');
        Schema::table('leads', function (Blueprint $table): void {
            $table->timestamp('consent_recorded_at')->nullable(false)->change();
            $table->string('notice_version')->nullable(false)->change();
            $table->timestamp('last_seen_at')->nullable(false)->change();
        });
    }
};
