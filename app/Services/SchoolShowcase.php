<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SchoolShowcase
{
    public function __construct(
        private LicensedCourseComposition $composition,
        private LicenseBalance $balance,
        private VideoUrl $videos,
        private CertificateTemplateResolver $certificates,
        private SchoolStorage $storage,
    ) {}

    /**
     * @param  array<string, string>  $attribution
     * @return array{
     *     courses: LengthAwarePaginator<int, Course>,
     *     certificatePreview: ?array{course_title: string, hours: int, image_url: string, url: string},
     *     testimonials: list<array{name: string, text: string, course_title?: string}>
     * }
     */
    public function catalog(School $school, string $search, array $attribution = []): array
    {
        $featuredIds = array_values(array_unique(array_map('intval', $school->school_page['featured_course_ids'] ?? [])));
        $query = $school->showcaseCourses()
            ->select(['id', 'school_id', 'title', 'slug', 'description', 'presentation_description', 'capture_enabled',
                'cover_path', 'cover_design', 'presentation_testimonials'])
            ->withCoverCounts()
            ->withCount(['contents as cover_materials' => fn (Builder $contents): Builder => $contents
                ->where('status', 'published')->where('type', 'pdf')->where(fn (Builder $items): Builder => $items
                ->where('access_level', 'paid')->orWhereIn('material_format', CourseAccess::FREE_MATERIAL_FORMATS))])
            ->when($search !== '', fn (Builder $courses): Builder => $courses->where('title', 'like', '%'.$search.'%'));
        foreach ($featuredIds as $id) {
            $query->orderByRaw('case when courses.id = ? then 0 else 1 end', [$id]);
        }

        $courses = $query->orderBy('title')->orderBy('id')->paginate(12)->appends($search === '' ? [] : ['q' => $search]);
        $page = $courses->getCollection();
        $certificatePreview = null;
        $testimonials = collect($school->school_page['testimonials'] ?? [])
            ->filter(PageTextDefaults::canPublish(...))->take(3)
            ->map(fn (array $review): array => ['name' => $review['name'], 'text' => $review['text']])
            ->values()->all();
        if ($page->isEmpty()) {
            return compact('courses', 'certificatePreview', 'testimonials');
        }

        $page->each->setRelation('school', $school);
        $page->load([
            'courseLicenses.schoolLicense.offer:id,producer_school_id,catalog_status',
            'plans' => fn (Builder $plans): Builder => $plans
                ->select(['id', 'course_id', 'price_cents', 'checkout_mode', 'checkout_url', 'pix_code', 'certificate_hours'])
                ->where('school_id', $school->id)->where('status', 'active')
                ->where('price_cents', '>', 0)->orderBy('price_cents')->orderBy('id'),
            'contents' => fn (Builder $contents): Builder => $contents->select(['id', 'course_id', 'access_level', 'video_url'])
                ->where('school_id', $school->id)->where('status', 'published')->where('type', 'video')
                ->whereIn('access_level', ['public', 'registered']),
        ]);

        $available = $this->balance->availableCatalogCourses($school, $page);
        $eligibleIds = $this->composition->catalogPlanIds($school, $available);
        $canShowPreview = $eligibleIds && $this->certificates->configured($school) && $this->storage->brand($school->id);

        foreach ($courses as $course) {
            $plans = $course->plans->whereIn('id', $eligibleIds)->filter(fn (Plan $plan): bool => match ($plan->checkout_mode) {
                'pix' => $school->supportWhatsapp() && filled($plan->pix_code),
                'manual' => (bool) $school->supportWhatsapp(),
                'external' => filter_var($plan->checkout_url, FILTER_VALIDATE_URL) && parse_url($plan->checkout_url, PHP_URL_SCHEME) === 'https',
                default => false,
            });

            $course->featured = in_array($course->id, $featuredIds, true);
            $course->card_description = trim(strip_tags($course->description ?: ($course->presentation_description ?? '')));
            $course->is_free_sample = $course->contents->contains(fn (Content $content): bool => ($content->access_level === 'public' || $course->acceptsRegistration()) && $this->videos->embed($content->video_url));
            $course->action_url = route('public.course', [$school->slug, $course->slug] + $attribution);
            $course->action_label = $course->is_free_sample ? 'Ver aula grátis' : 'Conhecer o curso';
            $course->price_label = ($school->school_page['show_prices'] ?? false) === true ? $this->priceLabel($plans) : null;
            $course->certificate_hours = $plans->max('certificate_hours');

            if ($canShowPreview && $certificatePreview === null && $course->certificate_hours > 0) {
                $plan = $plans->firstWhere('certificate_hours', $course->certificate_hours);
                $certificatePreview = [
                    'course_title' => $course->title,
                    'hours' => $plan->certificate_hours,
                    'image_url' => route('public.asset', [$school->slug, $course->slug, 'certificate', $plan->id]),
                    'url' => route('public.course', [$school->slug, $course->slug, 'certificados'] + $attribution),
                ];
            }
            foreach ($course->presentation_testimonials ?? [] as $review) {
                if (count($testimonials) === 3) {
                    break;
                }
                if (! PageTextDefaults::canPublish($review)) {
                    continue;
                }
                $testimonials[] = [
                    'name' => $review['name'],
                    'text' => $review['text'],
                    'course_title' => $course->title,
                ];
            }

            $course->unsetRelations();
            unset($course->presentation_testimonials);
        }

        return compact('courses', 'certificatePreview', 'testimonials');
    }

    /** @param Collection<int, Plan> $plans */
    private function priceLabel(Collection $plans): ?string
    {
        if ($plans->isEmpty()) {
            return null;
        }

        return ($plans->first()->price_cents < $plans->last()->price_cents ? 'A partir de ' : '').$plans->first()->formattedPrice();
    }
}
