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
            $table->boolean('presentation_enabled')->default(false);
            $table->string('presentation_style', 1)->default('C');
            $table->string('registration_display', 8)->default('button');
            $table->boolean('registration_required')->default(false);
            $table->boolean('presentation_show_plans')->default(false);
            $table->text('presentation_description')->nullable();
            $table->string('presentation_video_url', 2048)->nullable();
            $table->json('presentation_benefits')->nullable();
            $table->json('presentation_testimonials')->nullable();
            $table->boolean('commercial_bar_enabled')->default(true);
        });
        Schema::table('lead_access_tokens', function (Blueprint $table): void {
            $table->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete();
        });
        Schema::table('lead_course_interests', function (Blueprint $table): void {
            $table->timestamp('registered_at')->nullable();
        });
        DB::table('lead_course_interests')
            ->whereExists(fn ($query) => $query->from('leads')
                ->whereColumn('leads.id', 'lead_course_interests.lead_id')
                ->whereColumn('leads.first_course_id', 'lead_course_interests.course_id'))
            ->update(['registered_at' => DB::raw('created_at')]);
        Schema::table('analytics_events', function (Blueprint $table): void {
            $table->string('presentation_configuration', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('analytics_events', fn (Blueprint $table) => $table->dropColumn('presentation_configuration'));
        Schema::table('lead_course_interests', fn (Blueprint $table) => $table->dropColumn('registered_at'));
        Schema::table('lead_access_tokens', fn (Blueprint $table) => $table->dropConstrainedForeignId('course_id'));
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn([
            'presentation_enabled', 'presentation_style', 'registration_display', 'registration_required',
            'presentation_show_plans', 'presentation_description', 'presentation_video_url',
            'presentation_benefits', 'presentation_testimonials', 'commercial_bar_enabled',
        ]));
    }
};
