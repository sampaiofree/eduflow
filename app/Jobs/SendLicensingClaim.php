<?php

namespace App\Jobs;

use App\Models\School;
use App\Services\ChaitMessage;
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
        if (! $school || $school->status !== 'active' || ! $school->smtp_enabled || ! $school->smtp_verified_at || ! ($token = $activation->issue($this->orderId, $this->resend))) {
            return;
        }
        try {
            $buyer = $activation->buyer($order);
            ['credits' => $credits, 'bonus_credits' => $bonus] = $activation->globalCreditSummary($this->orderId);
            $url = rtrim(config('app.url'), '/').route('licensing.claim.show', $token, absolute: false);
            app(SchoolTransactionalEmail::class)->licensingClaim($connections, $school, $buyer['email'], $url, $credits, $bonus);
            DB::table('licensing_orders')->where('id', $this->orderId)->whereNull('verified_at')->update(['claim_state' => 'invited']);
        } catch (Throwable) {
            DB::table('licensing_orders')->where('id', $this->orderId)->whereNull('verified_at')->update(['claim_state' => 'invite_failed']);
            Log::warning('Falha no convite de licenciamento', ['order_id' => $this->orderId]);

            return;
        }

        if ($credits === 0 || $this->resend || ! $school->chait_enabled || ! $school->chait_verified_at || blank($buyer['phone'] ?? null)) {
            return;
        }
        try {
            $payload = ChaitMessage::creditNotice($school, 'credits-'.$this->orderId, $buyer['name'], $buyer['phone'], $credits, $bonus);
            $result = $connections->sendChait($school, $payload);
            if (($result['status'] ?? null) !== 'accepted') {
                Log::warning('Chait não confirmou o aviso de créditos', ['order_id' => $this->orderId, 'reason' => $result['reason'] ?? null]);
            }
        } catch (Throwable) {
            Log::warning('Falha no aviso de créditos por WhatsApp', ['order_id' => $this->orderId]);
        }
    }
}
