<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('default_home_variant', 16)->nullable()->change();
            $table->string('default_plan_variant', 16)->nullable();
            $table->string('default_certificate_variant', 16)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('schools')->select('id', 'default_home_variant')->chunkById(100, function ($schools): void {
            foreach ($schools as $school) {
                DB::table('courses')->where('school_id', $school->id)->whereNull('default_home_variant')
                    ->update(['default_home_variant' => $school->default_home_variant]);
            }
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->string('default_home_variant', 16)->default('comercial')->change();
            $table->dropColumn(['default_plan_variant', 'default_certificate_variant']);
        });
    }
};
