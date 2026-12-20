<?php

namespace App\Services;

use App\Jobs\DeleteLeadCertificateFiles;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class LeadDeletion
{
    public function __construct(private SchoolStorage $storage) {}

    public function delete(Lead $lead): void
    {
        Gate::authorize('delete', $lead);
        $this->storage->serialized($lead->school_id, function () use ($lead): void {
            $current = Lead::where('school_id', $lead->school_id)->lockForUpdate()->findOrFail($lead->id);
            Gate::authorize('delete', $current);
            $enrollmentIds = $current->enrollments()->lockForUpdate()->pluck('id')->all();
            if ($current->enrollments()->whereIn('course_id', DB::table('course_licenses')->select('course_id'))->exists()) {
                throw ValidationException::withMessages(['lead' => 'Este aluno possui histórico de licenciamento. Preserve o histórico e cancele as matrículas.']);
            }
            $certificates = $current->issuedCertificates()->lockForUpdate()->get();
            $paths = [];
            foreach ($certificates as $certificate) {
                foreach ([$certificate->front_image_path, $certificate->back_image_path] as $path) {
                    $prefix = 'schools/'.$current->school_id.'/courses/'.$certificate->course_id.'/certificate-issuance/issued/';
                    abort_if($path && ! $this->storage->authorizedPath($path, $prefix), 409, 'Arquivo de certificado fora do curso de origem.');
                    if ($path) {
                        $paths[] = $path;
                    }
                }
            }
            $settings = $paths === [] ? null : $this->storage->requireSettings($current->school_id);
            foreach (EnrollmentWebhookPurchase::where('school_id', $current->school_id)->lockForUpdate()->lazyById() as $purchase) {
                $related = in_array($purchase->notice_enrollment_id, $enrollmentIds, true);
                foreach ($purchase->results ?? [] as $result) {
                    $related = $related || in_array($result['enrollment_id'] ?? null, $enrollmentIds, true);
                }
                $phone = $purchase->data['whatsapp'] ?? null;
                if (is_string($phone)) {
                    try {
                        $related = $related || app(CourseAccess::class)->whatsapp($phone) === $current->whatsapp_normalized;
                    } catch (ValidationException) {
                        // Invalid historical phone numbers cannot identify this lead.
                    }
                }
                if ($related) {
                    $purchase->delete();
                }
            }
            $current->issuedCertificates()->delete();
            $current->enrollments()->delete();
            DB::table('lead_course_interests')->where('lead_id', $current->id)->delete();
            DB::table('lead_access_tokens')->where('lead_id', $current->id)->delete();
            $current->delete();
            if ($settings) {
                DeleteLeadCertificateFiles::dispatch($current->school_id, $settings->version, array_values(array_unique($paths)))->afterCommit();
            }
            Log::info('Cadastro de lead excluído', ['school_id' => $current->school_id, 'lead_id' => $current->id, 'user_id' => auth()->id()]);
        });
    }
}
