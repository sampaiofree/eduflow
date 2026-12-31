<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use Illuminate\Database\Seeder;

class PilotSchoolSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(['slug' => 'cr-cursos'], ['name' => 'CR Cursos', 'primary_color' => '#06498F', 'cta_color' => '#087E30']);
        $course = Course::firstOrCreate(['school_id' => $school->id, 'slug' => 'auxiliar-administrativo'], ['title' => 'Auxiliar Administrativo', 'status' => 'draft']);
        if ($course->plans()->exists()) {
            return;
        }
        $basic = Plan::create(['school_id' => $school->id, 'course_id' => $course->id, 'name' => 'Básico', 'price_cents' => 990, 'benefits' => ['10 videoaulas básicas'], 'sort_order' => 1]);
        $professional = Plan::create(['school_id' => $school->id, 'course_id' => $course->id, 'certificate_hours' => 40, 'name' => 'Profissional', 'price_cents' => 4990, 'benefits' => ['Aulas básicas e avançadas'], 'sort_order' => 2]);
        Plan::create(['school_id' => $school->id, 'course_id' => $course->id, 'certificate_hours' => 200, 'name' => 'Completo', 'price_cents' => 9700, 'benefits' => ['Aulas básicas e avançadas', 'Informática do Básico ao Avançado'], 'sort_order' => 3]);
        $course->update(['bar_plan_id' => $basic->id, 'recommended_plan_id' => $professional->id]);
    }
}
