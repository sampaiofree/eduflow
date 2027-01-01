<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LicensedCourseComposition
{
    public function required(Course $course): bool
    {
        $capabilities = app(SchoolCapabilities::class);

        return $capabilities->exclusive() && $capabilities->isLicensed($course->school);
    }

    public function hasOfficialOrigins(Course $course): bool
    {
        $officialId = app(SchoolCapabilities::class)->officialSchoolId();
        if ($officialId === null) {
            return false;
        }

        $links = $course->courseLicenses()->with('schoolLicense.offer')->get();

        return $this->officialLinks($course, $links, $officialId);
    }

    private function officialLinks(Course $course, Collection $links, int $officialId): bool
    {
        return $links->isNotEmpty() && $links->every(fn ($link): bool => $link->licensee_school_id === $course->school_id
            && $link->schoolLicense?->licensee_school_id === $course->school_id
            && $link->schoolLicense?->producer_school_id === $officialId
            && $link->schoolLicense?->offer?->producer_school_id === $officialId);
    }

    public function usable(Content $content, bool $verifyFiles = false): bool
    {
        if ($content->status !== 'published') {
            return false;
        }
        if ($content->type === 'video') {
            return (bool) app(VideoUrl::class)->embed($content->video_url);
        }
        if ($content->type !== 'pdf' || $content->material_format !== 'images') {
            return false;
        }
        $pages = $content->pages;
        $storage = app(SchoolStorage::class);
        $files = app(CourseFiles::class);
        $media = app(LicensedMaterialMedia::class);
        if ($media->shared($pages->first()?->image_path)) {
            if (! $storage->brand($content->school_id) || ! $media->sharedOrigin($content->course, $content, $pages)) {
                return false;
            }
        } else {
            if ($pages->isEmpty() || ! $storage->settings($content->school_id)) {
                return false;
            }
            if (! $this->validLocalPages($content, $content->isLicensed())) {
                return false;
            }
        }
        if ($verifyFiles) {
            try {
                foreach ($pages as $page) {
                    $files->validatePath($page->image_path, $content->course, 'material-page');
                }
            } catch (ValidationException) {
                return false;
            }
        }

        return true;
    }

    private function validLocalPages(Content $content, bool $licensed): bool
    {
        $storage = app(SchoolStorage::class);
        $media = app(LicensedMaterialMedia::class);
        $prefix = app(CourseFiles::class)->prefix($content->course);
        foreach ($content->pages as $page) {
            if ($page->school_id !== $content->school_id || ! $storage->authorizedPath($page->image_path, $prefix)
                || $media->shared($page->image_path) || ($licensed && ! $media->protectedPath($page->image_path))) {
                return false;
            }
        }

        return $content->pages->isNotEmpty();
    }

    /**
     * @param  Collection<int, Course>  $courses  Courses of one school with active plans and license origins loaded.
     * @return list<int>
     */
    public function catalogPlanIds(School $school, Collection $courses): array
    {
        if ($courses->isEmpty()) {
            return [];
        }
        if (! $this->required($courses->first())) {
            return $courses->flatMap(fn (Course $course): array => $course->plans->modelKeys())->all();
        }

        $officialId = app(SchoolCapabilities::class)->officialSchoolId();
        if ($officialId === null) {
            return [];
        }
        $courses = $courses->filter(fn (Course $course): bool => $this->officialLinks($course, $course->courseLicenses, $officialId))->keyBy('id');
        $planIds = $courses->flatMap(fn (Course $course): array => $course->plans->modelKeys());
        if ($planIds->isEmpty()) {
            return [];
        }

        [$eligible, $materials] = $this->planContentCandidates($school, $planIds);
        if ($materials->isEmpty()) {
            return $eligible->values()->all();
        }

        $media = app(LicensedMaterialMedia::class);
        $storage = app(SchoolStorage::class);
        $local = $shared = null;
        $ids = $materials->filter(function (Content $item) use ($courses, $school, $media, $storage, &$local, &$shared): bool {
            $item->setRelation('course', $courses[$item->course_id]);
            if ($media->shared($item->pages->first()?->image_path)) {
                $shared ??= (bool) $storage->brand($school->id);

                return $shared && $media->matchesOrigin($item->course, $item, $item->pages, $item);
            }
            $local ??= (bool) $storage->settings($school->id);

            return $local && $this->validLocalPages($item, true);
        })->pluck('plan_id');

        return $eligible->merge($ids)->unique()->values()->all();
    }

    /**
     * @param  Collection<int, int>  $planIds
     * @return array{Collection<int, int>, EloquentCollection<int, Content>} Plans with a usable video and workbooks for the remaining plans.
     */
    private function planContentCandidates(School $school, Collection $planIds): array
    {
        $contents = Content::query()->join('licensed_contents as l', 'l.content_id', '=', 'contents.id')
            ->join('course_licenses as origin', 'origin.id', '=', 'l.course_license_id')
            ->whereColumn('origin.course_id', 'contents.course_id')
            ->join('content_plan as p', 'p.content_id', '=', 'contents.id')->join('plans as a', 'a.id', '=', 'p.plan_id')
            ->whereColumn('l.course_id', 'contents.course_id')->whereColumn('a.course_id', 'contents.course_id')
            ->whereColumn('p.course_id', 'contents.course_id')->where('p.school_id', $school->id)->whereIn('p.plan_id', $planIds)
            ->where('a.school_id', $school->id)->where('a.status', 'active')
            ->where('contents.school_id', $school->id)->where('contents.status', 'published')->where('contents.access_level', 'paid')
            ->select(['contents.id', 'contents.school_id', 'contents.course_id', 'contents.status', 'contents.type',
                'contents.video_url', 'contents.material_format', 'l.source_key', 'l.source_revision', 'p.plan_id'])->get();

        $eligible = $contents->where('type', 'video')->filter(fn (Content $video): bool => $this->usable($video))->pluck('plan_id')->unique();
        $materials = $contents->where('type', 'pdf')->where('material_format', 'images')->whereNotIn('plan_id', $eligible);

        return [$eligible, $materials->load('pages:id,school_id,content_id,image_path')];
    }

    public function checkoutAvailable(Course $course, Plan ...$plans): bool
    {
        return $plans && app(LicenseBalance::class)->admitsNewEnrollments($course)
            && $this->plansHaveContent($course, ...$plans);
    }

    private function plansHaveContent(Course $course, Plan ...$plans): bool
    {
        foreach ($plans as $plan) {
            if ($plan->status !== 'active' || $plan->school_id !== $course->school_id || $plan->course_id !== $course->id) {
                return false;
            }
        }
        if (! $this->required($course)) {
            return true;
        }

        $planIds = collect($plans)->pluck('id');
        [$eligible, $materials] = $this->planContentCandidates($course->school, $planIds);
        $pending = $planIds->diff($eligible);
        foreach ($materials->groupBy('id') as $copies) {
            $ids = $copies->pluck('plan_id');
            if ($pending->intersect($ids)->isEmpty()) {
                continue;
            }
            $book = $copies->first()->setRelation('course', $course);
            if ($this->workbookAvailable($book)) {
                $pending = $pending->diff($ids);
                if ($pending->isEmpty()) {
                    break;
                }
            }
        }

        return $pending->isEmpty();
    }

    private function workbookAvailable(Content $book): bool
    {
        $media = app(LicensedMaterialMedia::class);
        if (! $media->shared($book->pages->first()?->image_path)) {
            return $this->usable($book, true);
        }

        try {
            $media->validateSharedWorkbook($book->course, $book, $book->pages);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    private function eligibleContents(Course $course, bool $verifyFiles = false): Collection
    {
        if (! $this->hasOfficialOrigins($course)) {
            return collect();
        }

        $provenance = DB::table('licensed_contents')->where('course_id', $course->id)
            ->whereIn('course_license_id', $course->courseLicenses()->select('id'))->get()->keyBy('content_id');

        return $course->contents()->where('status', 'published')->whereIn('id', $provenance->keys())->with(['pages', 'plans'])->get()
            ->filter(fn (Content $content): bool => ! app(LicenseImport::class)->tooFree($content->access_level, $provenance[$content->id]->free_ceiling)
                && $this->usable($content, $verifyFiles));
    }

    public function eligiblePlanIds(Course $course, bool $verifyFiles = false): array
    {
        if (! $this->required($course)) {
            return $course->plans()->where('status', 'active')->pluck('id')->all();
        }

        return $this->eligibleContents($course, $verifyFiles)->where('access_level', 'paid')
            ->flatMap(fn (Content $content) => $content->plans->where('status', 'active')->where('school_id', $course->school_id)->where('course_id', $course->id)->pluck('id'))
            ->unique()->values()->all();
    }

    public function planEligible(Plan $plan, bool $verifyFiles = false): bool
    {
        if ($verifyFiles) {
            $course = $plan->course;

            return (! $this->required($course) || $this->hasOfficialOrigins($course))
                && $this->plansHaveContent($course, $plan);
        }

        return $plan->status === 'active' && (! $this->required($plan->course) || in_array($plan->id, $this->eligiblePlanIds($plan->course, $verifyFiles), true));
    }

    public function assertPublishable(Course $course, bool $verifyFiles = false): void
    {
        if (! $this->required($course)) {
            return;
        }
        if (! $this->hasOfficialOrigins($course)) {
            throw ValidationException::withMessages(['license' => 'Crie o curso a partir de uma licença oficial do EduFlow.']);
        }
        $eligible = $this->eligibleContents($course, $verifyFiles);
        $plans = $course->plans()->where('status', 'active')->get();
        if ($plans->isEmpty()) {
            if (! $eligible->contains(fn (Content $content): bool => $content->access_level === 'public' || ($content->access_level === 'registered' && $course->acceptsRegistration()))) {
                throw ValidationException::withMessages(['plans' => 'Publique pelo menos uma amostra licenciada do EduFlow antes de publicar sem planos.']);
            }

            return;
        }
        $valid = $eligible->where('access_level', 'paid')->flatMap(fn (Content $content) => $content->plans->pluck('id'))->unique();
        $missing = $plans->whereNotIn('id', $valid);
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['plans' => 'Inclua pelo menos uma aula ou apostila paga do EduFlow em cada plano: '.$missing->pluck('name')->join(', ').'.']);
        }
    }

    /** @return list<string> */
    public function acquiredContent(Course $course): array
    {
        if (! $this->required($course)) {
            return [];
        }

        return DB::table('content_plan')->join('contents', 'contents.id', '=', 'content_plan.content_id')
            ->where('content_plan.course_id', $course->id)->where('contents.status', 'published')->where('contents.access_level', 'paid')
            ->whereIn('content_plan.plan_id', DB::table('enrollments')->where('course_id', $course->id)->whereIn('status', ['active', 'revoked'])->select('plan_id'))
            ->get(['content_plan.plan_id', 'content_plan.content_id'])->groupBy('content_id')
            ->flatMap(function (Collection $rows, int $contentId): array {
                $content = Content::find($contentId);

                return $content && $this->usable($content) ? $rows->map(fn ($row): string => $row->plan_id.':'.$row->content_id)->all() : [];
            })->all();
    }

    public function assertAcquiredContent(Course $course, array $before): void
    {
        if (array_diff($before, $this->acquiredContent($course)) !== []) {
            throw ValidationException::withMessages(['plans' => 'Este conteúdo já foi concedido a alunos. Preserve suas associações e crie um novo plano para alterar a oferta.']);
        }
    }
}
