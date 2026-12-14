<?php

namespace App\Console\Commands;

use App\Models\LeadCourseInterest;
use App\Services\LeadRegistrationChaitDelivery;
use Illuminate\Console\Command;

class ReconcileLeadRegistrationNotices extends Command
{
    protected $signature = 'eduflow:reconcile-lead-registration-notices';

    protected $description = 'Recupera notificações Chait pendentes e identifica envios sem confirmação';

    public function handle(LeadRegistrationChaitDelivery $delivery): int
    {
        LeadCourseInterest::whereIn('delivery->chait->status', ['pending', 'sending'])
            ->chunkById(100, function ($interests) use ($delivery): void {
                foreach ($interests as $interest) {
                    $delivery->reconcile($interest);
                }
            });

        return self::SUCCESS;
    }
}
