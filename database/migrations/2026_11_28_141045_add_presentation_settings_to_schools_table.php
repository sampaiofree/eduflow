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
        Schema::table('schools', function (Blueprint $table) {
            $table->string('default_home_variant', 16)->default('comercial');
            $table->string('default_plan_variant', 16)->default('completos');
            $table->string('default_certificate_variant', 16)->default('grade');
            $table->text('footer_notice')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn(['default_home_variant', 'default_plan_variant', 'default_certificate_variant', 'footer_notice']);
        });
    }
};
