<?php

namespace App\Jobs;

use App\Models\School;
use App\Services\LicenseActivation;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolTransactionalEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendLicensingClaim implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $orderId, public bool $resend = false) {}

    public function handle(LicenseActivation $activation, SchoolIntegrationConnections $connections): void
    {
        $order = DB::table('licensing_orders')->find($this->orderId);
        $school = $order ? School::find($order->producer_school_id) : null;
        if (! $school || ! $school->smtp_enabled || ! $school->smtp_verified_at || ! ($token = $activation->issue($this->orderId, $this->resend))) {
            return;
        }
        try {
            $buyer = $activation->buyer($order);
            app(SchoolTransactionalEmail::class)->licensingClaim($connections, $school, $buyer['email'], route('licensing.claim.show', $token));
            DB::table('licensing_orders')->where('id', $this->orderId)->whereNull('verified_at')->update(['claim_state' => 'invited']);
        } catch (Throwable) {
            DB::table('licensing_orders')->where('id', $this->orderId)->whereNull('verified_at')->update(['claim_state' => 'invite_failed']);
            Log::warning('Falha no convite de licenciamento', ['order_id' => $this->orderId]);
        }
    }
}
