<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\LicensingOffer;
use App\Models\Plan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommercialTemplate
{
    public function snapshot(Course $source, Collection $items): array
    {
        $source->load(['plans.contents', 'certificates.plans']);
        $allowed = $items->pluck('content_id');
        $paid = $items->where('free_ceiling', 'paid')->pluck('content_id');
        $plans = [];
        foreach ($source->plans as $plan) {
            $ids = $plan->contents->pluck('id');
            if ($ids->diff($allowed)->isNotEmpty() || $ids->intersect($paid)->isEmpty()) {
                throw ValidationException::withMessages(['template' => 'Revise os conteúdos autorizados do plano '.$plan->name.'. Inclua pelo menos um item pago.']);
            }
            $plans[$plan->id] = $plan->only(['name', 'subtitle', 'price_cents', 'benefits', 'button_text', 'highlight_text', 'sort_order']) + ['contents' => $ids->all(), 'upgrade' => $plan->upsell_enabled ? $plan->upsell_plan_id : null];
        }
        if (! $plans) {
            throw ValidationException::withMessages(['template' => 'Crie um plano com preço e conteúdo pago ou disponibilize somente o conteúdo.']);
        }
        $certificates = [];
        foreach ($source->certificates as $certificate) {
            $certificates[] = $certificate->only(['title', 'hours', 'requirements', 'description', 'curriculum_text', 'sort_order']) + ['plans' => $certificate->plans->pluck('id')->all()];
        }
        $course = $source->only(['cover_design', 'description', 'certificate_title', 'bar_headline', 'bar_button_text', 'commercial_bar_enabled', 'default_home_variant', 'plans_layout', 'default_plan_variant', 'plan_page_title', 'plan_page_description', 'certificate_page_title', 'certificate_page_description', 'presentation_enabled', 'presentation_style', 'presentation_description', 'presentation_benefits', 'presentation_show_plans', 'learning_title', 'learning_description', 'conversion_texts']);
        $template = compact('course', 'plans', 'certificates');
        array_walk_recursive($template, static function (mixed $value): void {
            if (is_string($value) && preg_match('~https?:|www\.|@|wa\.me|<[^>]+>|(?:\d[\s().+-]*){10,}~iu', $value)) {
                throw ValidationException::withMessages(['template' => 'Remova contatos, links e marcações comerciais antes de autorizar o modelo.']);
            }
        });

        return $template + ['cover' => $source->coverDesign() ? null : $source->cover_path, 'video' => $source->presentation_video_url, 'bar' => $source->bar_plan_id, 'recommended' => $source->recommended_plan_id];
    }

    public function apply(LicensingOffer $offer, Course $target, array $copies, array &$created): void
    {
        $template = $offer->commercial_template;
        $contents = collect($copies)->mapWithKeys(fn (array $copy): array => [$copy['selection']['content_id'] => $copy['selection']['source_key']]);
        $local = DB::table('licensed_contents')->where('course_id', $target->id)->pluck('content_id', 'source_key');
        $pivot = ['school_id' => $target->school_id, 'course_id' => $target->id];
        $plans = [];
        foreach ($template['plans'] as $id => $data) {
            $ids = [];
            foreach ($data['contents'] as $sourceId) {
                $content = $local->get($contents->get($sourceId));
                if (! $content) {
                    throw ValidationException::withMessages(['template' => 'Falta conteúdo autorizado em '.$data['name']]);
                }
                $ids[] = $content;
            }
            $plan = Plan::create($pivot + array_diff_key($data, array_flip(['contents', 'upgrade'])) + ['status' => 'inactive', 'checkout_url' => null, 'delivery_info' => 'Após a confirmação do pagamento, a escola enviará as instruções de acesso.']);
            $plan->contents()->syncWithPivotValues($ids, $pivot);
            $plans[$id] = $plan->id;
        }
        foreach ($template['plans'] as $id => $data) {
            if (isset($plans[$data['upgrade']])) {
                DB::table('plans')->where('id', $plans[$id])->update(['suggested_upsell_id' => $plans[$data['upgrade']]]);
            }
        }
        foreach ($template['certificates'] as $data) {
            $certificate = new Certificate;
            $certificate->forceFill($pivot + array_diff_key($data, ['plans' => true]) + ['partner_review' => 'pending', 'template_mode' => 'school_default', 'status' => 'draft', 'issue_enabled' => false])->save();
            $certificate->plans()->syncWithPivotValues(array_values(array_intersect_key($plans, array_flip($data['plans']))), $pivot);
        }
        if ($path = $template['cover']) {
            $files = app(CourseFiles::class);
            $storage = app(SchoolStorage::class);
            $files->validatePath($path, $offer->sourceCourse, 'image');
            $settings = $storage->requireBrand($target->school_id);
            $new = $files->prefix($target).'covers/'.Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION);
            $created[] = $new;
            if (! $storage->perform(fn (): bool => $storage->disk($settings)->copy($path, $new))) {
                throw new MediaUnavailable;
            }
            $storage->track($settings, $new, $storage->metadata($settings, $new)['size']);
            $target->cover_path = $new;
        }
        $target->forceFill($template['course'] + ['presentation_video_url' => $template['video'], 'bar_plan_id' => $plans[$template['bar']] ?? null, 'recommended_plan_id' => $plans[$template['recommended']] ?? null])->save();
    }
}
