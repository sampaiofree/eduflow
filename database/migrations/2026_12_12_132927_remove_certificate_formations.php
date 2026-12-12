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
        Schema::table('certificates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('formation_id');
        });
        Schema::dropIfExists('certificate_formations');
    }

    /**
     * Restore the schema without recovering discarded formation names or links.
     */
    public function down(): void
    {
        Schema::create('certificate_formations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('normalized_name');
            $table->timestamps();
            $table->unique(['school_id', 'course_id', 'normalized_name'], 'certificate_formations_context_name_unique');
        });
        Schema::table('certificates', function (Blueprint $table) {
            $table->foreignId('formation_id')->nullable()->constrained('certificate_formations')->nullOnDelete();
        });
    }
};
