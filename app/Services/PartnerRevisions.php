<?php

namespace App\Services;

use App\Jobs\CopyLicensedCourse;
use App\Models\Content;
use App\Models\Course;
use App\Models\LicensingOffer;
use App\Models\SchoolLicense;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PartnerRevisions
{
    public function schedule(Content $source): void
    {
        if (! auth()->user()?->is_superadmin || $source->school_id !== app(SchoolCapabilities::class)->officialSchoolId() || $source->status !== 'published') {
            return;
        }
        $offer = LicensingOffer::where('source_course_id', $source->course_id)->where('producer_school_id', $source->school_id)->where('catalog_status', 'available')->first();
        if (! $offer) {
            return;
        }
        $item = app(LicensingOfferWriter::class)->items($offer)->firstWhere('content_id', $source->id);
        if (! $item) {
            return;
        }
        $selection = collect((array) $item)->only(['id', 'content_id', 'source_key', 'revision', 'free_ceiling'])->all();
        $copies = DB::table('licensed_contents as c')->join('course_licenses as l', 'l.id', '=', 'c.course_license_id')
            ->join('school_licenses as s', 's.id', '=', 'l.school_license_id')->join('schools', 'schools.id', '=', 's.licensee_school_id')
            ->whereNotNull('schools.partner_since')->where('schools.status', 'active')->where('s.offer_id', $offer->id)
            ->where('s.state', 'active')->whereNull('s.restriction')->where('c.source_key', $item->source_key)->where('c.source_revision', '!=', $item->revision)
            ->select(['c.id', 'c.course_id', 'c.source_revision', 'c.content_id', 's.licensee_school_id', 'l.school_license_id'])->orderBy('c.id')->get();
        $links = DB::table('course_licenses')->whereIn('course_id', $copies->pluck('course_id'))->orderBy('school_license_id')->get()->groupBy('course_id');
        foreach ($copies as $copy) {
            $command = hash('sha256', json_encode([$copy->id, $copy->source_revision, $item->revision], JSON_THROW_ON_ERROR));
            $manifest = ['fingerprint' => $command, 'items' => [$selection], 'new' => false, 'update' => true, 'previous' => $copy->source_revision, 'content' => $copy->content_id, 'links' => $links[$copy->course_id]->pluck('school_license_id')->all()];
            $query = DB::table('licensing_imports')->where('licensee_school_id', $copy->licensee_school_id)->where('command_id', $command);
            if (! $query->exists()) {
                $id = DB::table('licensing_imports')->insertGetId(['licensee_school_id' => $copy->licensee_school_id, 'course_id' => $copy->course_id, 'school_license_id' => $copy->school_license_id, 'actor_id' => auth()->id(), 'command_id' => $command, 'manifest' => Crypt::encryptString(json_encode($manifest, JSON_THROW_ON_ERROR)), 'state' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                CopyLicensedCourse::dispatch($id)->afterCommit();
            }
        }
    }

    public function restore(Course $course, int $revision): void
    {
        Gate::authorize('update', $course);
        app(SchoolStorage::class)->serialized($course->school_id, function () use ($course, $revision): void {
            $course = Course::lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $course);
            $snapshot = DB::table('partner_revisions')->whereIn('content_id', $course->contents()->select('id'))->find($revision);
            abort_unless($snapshot && $course->school->partner_since, 404);
            $item = $course->contents()->lockForUpdate()->findOrFail($snapshot->content_id);
            $origin = $item->licensedCopy();
            abort_unless($origin && $origin->source_key === $snapshot->source_key, 404);
            $license = SchoolLicense::where('licensee_school_id', $course->school_id)->lockForUpdate()->findOrFail($course->courseLicenses()->findOrFail($origin->course_license_id)->school_license_id);
            app(LicenseImport::class)->assertAvailable($license);
            $data = json_decode(Crypt::decryptString($snapshot->snapshot), true, flags: JSON_THROW_ON_ERROR);
            if (app(LicenseImport::class)->tooFree($item->access_level, $data['ceiling'])) {
                throw ValidationException::withMessages(['revision' => 'Confira o nível de acesso antes de restaurar.']);
            }
            $item->pages()->delete();
            foreach ($data['pages'] as $page) {
                $item->pages()->create(['school_id' => $course->school_id] + $page);
            }
            DB::table('contents')->where('id', $item->id)->update(['title' => $data['title'], 'description' => $data['description'], 'video_url' => $data['video_url'], 'file_version' => $item->file_version + 1, 'updated_at' => now()]);
            DB::table('licensed_contents')->where('id', $origin->id)->update(['source_revision' => $snapshot->revision]);
            if (! app(LicensedCourseComposition::class)->usable($item->fresh(), true)) {
                throw ValidationException::withMessages(['revision' => 'Não foi possível validar a versão. A versão atual foi mantida.']);
            }
            app(PartnerPlatform::class)->audit($course->school_id, 'restore_version', ['content' => $item->id, 'revision' => $revision]);
        });
    }
}
