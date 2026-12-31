<?php

namespace App\Services;

use App\Models\Course;
use App\Models\SchoolLicense;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PartnerRevisions
{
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
