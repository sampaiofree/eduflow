<?php

namespace App\Jobs;

use App\Models\School;
use App\Services\CreditLedger;
use App\Services\LicenseActivation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProcessLicensingOrder implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $orderId) {}

    public function handle(CreditLedger $ledger, LicenseActivation $activation): void
    {
        DB::transaction(function () use ($ledger): void {
            $order = DB::table('licensing_orders')->find($this->orderId);
            if (! $order) {
                return;
            }
            School::whereIn('id', array_filter([$order->producer_school_id, $order->target_school_id]))->orderBy('id')->lockForUpdate()->get();
            foreach (DB::table('licensing_order_items')->where('order_id', $this->orderId)->where('state', 'reversal_pending')->orderBy('id')->get() as $item) {
                $ledger->reverse($item->id);
            }
        }, 3);
        $activation->grantVerified($this->orderId);
    }
}
