<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['plans', 'enrollments'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unsignedInteger('certificate_hours')->nullable();
            });
        }

        Schema::table('issued_certificates', function (Blueprint $table): void {
            $table->unsignedBigInteger('certificate_id')->nullable()->change();
        });

        Schema::rename('certificates', 'legacy_certificates');
        Schema::rename('certificate_plan', 'legacy_certificate_plan');

        $this->migrateHours();
        $this->preserveIssuedDocuments();
        $this->migrateCommercialTemplates();
    }

    private function migrateHours(): void
    {
        DB::table('plans')->select(['id', 'course_id', 'school_id'])->chunkById(200, function (Collection $plans): void {
            $links = DB::table('legacy_certificate_plan as cp')->join('legacy_certificates as c', 'cp.certificate_id', '=', 'c.id')
                ->whereColumn('cp.course_id', 'c.course_id')->whereColumn('cp.school_id', 'c.school_id')
                ->whereIn('cp.plan_id', $plans->pluck('id'))->where('c.status', 'published')
                ->get(['cp.plan_id', 'c.id', 'c.course_id', 'c.school_id', 'c.hours', 'c.issue_enabled', 'c.partner_review'])->groupBy('plan_id');
            foreach ($plans as $plan) {
                $items = $links->get($plan->id);
                if ($items === null || $items->count() !== 1) {
                    continue;
                }
                $item = $items->first();
                if (! $item->issue_enabled || $item->partner_review === 'pending' || $item->course_id !== $plan->course_id || $item->school_id !== $plan->school_id) {
                    continue;
                }
                DB::table('plans')->where('id', $plan->id)->update(['certificate_hours' => $item->hours]);
                DB::table('enrollments')->where('plan_id', $plan->id)->where('school_id', $plan->school_id)
                    ->where('course_id', $plan->course_id)->update(['certificate_hours' => $item->hours]);
            }
        });

    }

    private function preserveIssuedDocuments(): void
    {
        Schema::table('issued_certificates', function (Blueprint $table): void {
            $table->boolean('primary_record')->nullable()->default(true);
        });

        // Historical duplicates remain verifiable. Only the current document occupies the unique slot.
        DB::table('issued_certificates')->select(['lead_id', 'course_id'])->groupBy('lead_id', 'course_id')
            ->havingRaw('count(*) > 1')->orderBy('lead_id')->orderBy('course_id')->chunk(200, function (Collection $groups): void {
                foreach ($groups as $group) {
                    $records = DB::table('issued_certificates')->where('lead_id', $group->lead_id)->where('course_id', $group->course_id);
                    $primary = (clone $records)->orderByRaw("case when status = 'issued' then 0 when status = 'disabled' then 1 else 2 end")
                        ->orderByDesc('issued_at')->latest('id')->value('id');
                    $records->where('id', '!=', $primary)->update(['primary_record' => null]);
                }
            });
        Schema::table('issued_certificates', function (Blueprint $table): void {
            $table->unique(['lead_id', 'course_id', 'primary_record'], 'issued_certificates_per_course');
        });
    }

    private function migrateCommercialTemplates(): void
    {
        DB::table('licensing_offers')->whereNotNull('commercial_template')->chunkById(100, function (Collection $offers): void {
            foreach ($offers as $offer) {
                $template = json_decode($offer->commercial_template, true, flags: JSON_THROW_ON_ERROR);
                foreach ($template['plans'] ?? [] as $id => $plan) {
                    $matches = collect($template['certificates'] ?? [])->filter(fn (array $item): bool => in_array($id, $item['plans'] ?? [], true));
                    $template['plans'][$id]['certificate_hours'] = $matches->count() === 1 ? $matches->first()['hours'] : null;
                }
                unset($template['certificates']);
                DB::table('licensing_offers')->where('id', $offer->id)->update(['commercial_template' => json_encode($template, JSON_THROW_ON_ERROR)]);
            }
        });
    }

    public function down(): void
    {
        if (DB::table('issued_certificates')->whereNull('certificate_id')->exists()
            || DB::table('plans')->whereNotNull('certificate_hours')->exists()
            || DB::table('enrollments')->whereNotNull('certificate_hours')->exists()
            || DB::table('licensing_offers')->whereNotNull('commercial_template')->exists()) {
            throw new RuntimeException('Há dados de certificação por plano. Restaure o backup anterior à migração para reverter a mudança.');
        }
        Schema::rename('legacy_certificate_plan', 'certificate_plan');
        Schema::rename('legacy_certificates', 'certificates');
        Schema::table('issued_certificates', function (Blueprint $table): void {
            $table->dropUnique('issued_certificates_per_course');
            $table->dropColumn('primary_record');
        });
        Schema::table('issued_certificates', function (Blueprint $table): void {
            $table->unsignedBigInteger('certificate_id')->nullable(false)->change();
        });
        foreach (['plans', 'enrollments'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('certificate_hours');
            });
        }
    }
};
