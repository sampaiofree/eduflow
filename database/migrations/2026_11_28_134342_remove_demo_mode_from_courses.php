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
        DB::transaction(function (): void {
            $formerDemoCourses = DB::table('courses')->where('is_demo', true);

            DB::table('plans')
                ->whereIn('course_id', (clone $formerDemoCourses)->select('id'))
                ->whereIn('checkout_url', [
                    'https://example.com/eduflow-demo/básico',
                    'https://example.com/eduflow-demo/profissional',
                    'https://example.com/eduflow-demo/completo',
                ])
                ->update(['checkout_url' => null]);

            if (! app()->environment(['local', 'testing'])) {
                $formerDemoCourses->where('status', 'published')->update(['status' => 'draft']);
            }
        });

        Schema::table('courses', function (Blueprint $table): void {
            $table->dropColumn('is_demo');
        });
    }

    /**
     * Restore the column without reinstating simulated checkouts or publication states.
     */
    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->boolean('is_demo')->default(false);
        });
    }
};
