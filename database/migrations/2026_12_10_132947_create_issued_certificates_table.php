<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issued_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('certificate_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('draft');
            $table->string('student_name');
            $table->boolean('name_changed_once')->default(false);
            $table->boolean('show_cpf')->default(false);
            $table->text('cpf')->nullable();
            $table->date('start_date')->nullable();
            $table->date('completion_date')->nullable();
            $table->string('school_name_snapshot')->nullable();
            $table->string('certificate_title_snapshot')->nullable();
            $table->string('course_title_snapshot')->nullable();
            $table->unsignedInteger('hours_snapshot')->nullable();
            $table->char('verification_token', 64)->nullable()->unique();
            $table->string('front_image_path')->nullable();
            $table->string('back_image_path')->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->timestamps();

            $table->unique(['certificate_id', 'lead_id']);
            $table->index(['school_id', 'lead_id', 'status', 'issued_at'], 'issued_certificates_student_history_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_certificates');
    }
};
