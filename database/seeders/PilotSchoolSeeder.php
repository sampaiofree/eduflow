<?php

namespace Database\Seeders;

use App\Models\Certificate;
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
        if ($course->plans()->exists() || $course->certificates()->exists()) {
            return;
        }
        $admin = Certificate::create(['school_id' => $school->id, 'course_id' => $course->id, 'title' => 'Auxiliar Administrativo', 'hours' => 40]);
        $computing = Certificate::create(['school_id' => $school->id, 'course_id' => $course->id, 'title' => 'Informática do Básico ao Avançado', 'hours' => 200]);
        $basic = Plan::create(['school_id' => $school->id, 'course_id' => $course->id, 'name' => 'Básico', 'price_cents' => 990, 'benefits' => ['10 videoaulas básicas'], 'sort_order' => 1]);
        $professional = Plan::create(['school_id' => $school->id, 'course_id' => $course->id, 'name' => 'Profissional', 'price_cents' => 4990, 'benefits' => ['Aulas básicas e avançadas'], 'sort_order' => 2]);
        $complete = Plan::create(['school_id' => $school->id, 'course_id' => $course->id, 'name' => 'Completo', 'price_cents' => 9700, 'benefits' => ['Aulas básicas e avançadas', 'Informática do Básico ao Avançado'], 'sort_order' => 3]);
        $pivot = ['school_id' => $school->id, 'course_id' => $course->id];
        $professional->certificates()->attach($admin->id, $pivot);
        $complete->certificates()->attach([$admin->id => $pivot, $computing->id => $pivot]);
        $course->update(['bar_plan_id' => $basic->id, 'recommended_plan_id' => $professional->id]);
    }
}
