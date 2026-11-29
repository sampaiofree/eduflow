<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7)->default('#06498F');
            $table->string('cta_color', 7)->default('#087E30');
            $table->string('whatsapp', 20)->nullable();
            $table->text('legal_info')->nullable();
            $table->text('terms_url')->nullable();
            $table->text('privacy_url')->nullable();
            $table->string('meta_pixel_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::create('school_user', function (Blueprint $table): void {
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['school_id', 'user_id']);
        });
        Schema::create('courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('meta_pixel_id')->nullable();
            $table->boolean('requires_commercial_review')->default(false);
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->unique(['school_id', 'slug']);
            $table->index(['school_id', 'status']);
        });
        Schema::create('modules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'type', 'sort_order']);
        });
        Schema::create('contents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_free')->default(false);
            $table->string('status')->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('pdf_path')->nullable();
            $table->unsignedInteger('file_version')->default(1);
            $table->text('video_url')->nullable();
            $table->timestamps();
            $table->index(['course_id', 'type', 'status', 'module_id', 'sort_order'], 'contents_public_list');
        });
        Schema::create('certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->unsignedInteger('hours');
            $table->string('model_image_path')->nullable();
            $table->text('description')->nullable();
            $table->text('requirements')->nullable();
            $table->string('status')->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'status', 'sort_order']);
        });
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('subtitle')->nullable();
            $table->unsignedBigInteger('price_cents');
            $table->json('benefits')->nullable();
            $table->text('checkout_url')->nullable();
            $table->string('button_text')->default('Escolher plano');
            $table->text('delivery_info')->nullable();
            $table->string('highlight_text')->default('Recomendado');
            $table->string('status')->default('inactive');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'status', 'sort_order']);
        });
        Schema::table('courses', function (Blueprint $table): void {
            $table->foreignId('bar_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->foreignId('recommended_plan_id')->nullable()->constrained('plans')->nullOnDelete();
        });
        Schema::create('certificate_plan', function (Blueprint $table): void {
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('certificate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->primary(['certificate_id', 'plan_id']);
        });
        Schema::create('content_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('payload_hash', 64);
            $table->unsignedInteger('item_count');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_imports');
        Schema::dropIfExists('certificate_plan');
        Schema::table('courses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('bar_plan_id');
            $table->dropConstrainedForeignId('recommended_plan_id');
        });
        foreach (['plans', 'certificates', 'contents', 'modules', 'courses', 'school_user', 'schools'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
