<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('plan_page_title')->nullable();
            $table->text('plan_page_description')->nullable();
            $table->string('certificate_page_title')->nullable();
            $table->text('certificate_page_description')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['plan_page_title', 'plan_page_description', 'certificate_page_title', 'certificate_page_description']);
        });
    }
};
