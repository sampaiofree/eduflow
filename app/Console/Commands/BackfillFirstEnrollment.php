<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillFirstEnrollment extends Command
{
    protected $signature = 'eduflow:backfill-first-enrollment';

    protected $description = 'Preserva a primeira matrícula conhecida dos cursos antigos';

    public function handle(): int
    {
        $count = 0;
        DB::table('courses')->whereNull('first_enrolled_at')->select('id')->chunkById(500, function ($courses) use (&$count): void {
            $first = DB::table('enrollments')->whereIn('course_id', $courses->pluck('id'))->groupBy('course_id')->selectRaw('course_id, MIN(created_at) AS first_at')->get();
            foreach ($first as $row) {
                $count += DB::table('courses')->where('id', $row->course_id)->whereNull('first_enrolled_at')->update(['first_enrolled_at' => $row->first_at]);
            }
        });
        $this->info($count.' cursos atualizados.');

        return self::SUCCESS;
    }
}
