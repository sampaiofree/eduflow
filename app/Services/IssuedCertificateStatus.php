<?php

namespace App\Services;

use App\Models\IssuedCertificate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class IssuedCertificateStatus
{
    public function setActive(User $administrator, IssuedCertificate $certificate, bool $active): void
    {
        DB::transaction(function () use ($administrator, $certificate, $active): void {
            $current = IssuedCertificate::query()->lockForUpdate()->findOrFail($certificate->id);
            Gate::forUser($administrator)->authorize('update', $current);
            abort_unless(in_array($current->status, ['issued', 'disabled'], true), 409);
            $status = $active ? 'issued' : 'disabled';
            if ($current->status === $status) {
                return;
            }

            $previous = $current->status;
            $current->forceFill(['status' => $status])->save();
            Log::info('Status do certificado alterado', [
                'school_id' => $current->school_id, 'issued_certificate_id' => $current->id,
                'user_id' => $administrator->id, 'previous_status' => $previous, 'status' => $status,
            ]);
        });
    }
}
