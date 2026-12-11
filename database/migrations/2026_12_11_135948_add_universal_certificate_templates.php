<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->string('certificate_template_front_path')->nullable();
            $table->string('certificate_template_back_path')->nullable();
            $table->json('certificate_layout_map')->nullable();
        });
        Schema::table('courses', function (Blueprint $table): void {
            $table->string('certificate_title')->nullable();
        });
        Schema::table('certificates', function (Blueprint $table): void {
            $table->string('template_mode', 20)->default('custom');
            $table->mediumText('curriculum_text')->nullable();
        });
        Schema::table('issued_certificates', function (Blueprint $table): void {
            $table->string('course_certificate_title_snapshot')->nullable();
            $table->mediumText('curriculum_snapshot')->nullable();
            $table->string('template_mode_snapshot', 20)->nullable();
            $table->string('template_revision_snapshot', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('issued_certificates', fn (Blueprint $table) => $table->dropColumn(['course_certificate_title_snapshot', 'curriculum_snapshot', 'template_mode_snapshot', 'template_revision_snapshot']));
        Schema::table('certificates', fn (Blueprint $table) => $table->dropColumn(['template_mode', 'curriculum_text']));
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('certificate_title'));
        Schema::table('schools', fn (Blueprint $table) => $table->dropColumn(['certificate_template_front_path', 'certificate_template_back_path', 'certificate_layout_map']));
    }
};
