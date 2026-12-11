<?php

namespace App\Console\Commands;

use App\Models\Enrollment;
use App\Services\EnrollmentChaitDelivery;
use Illuminate\Console\Command;

class ReconcileEnrollmentNotices extends Command
{
    protected $signature = 'eduflow:reconcile-enrollment-notices';

    protected $description = 'Recupera notificações Chait pendentes e identifica envios sem confirmação';

    public function handle(EnrollmentChaitDelivery $delivery): int
    {
        Enrollment::whereIn('delivery->chait->status', ['pending', 'sending'])
            ->chunkById(100, function ($enrollments) use ($delivery): void {
                foreach ($enrollments as $enrollment) {
                    $delivery->reconcile($enrollment);
                }
            });

        return self::SUCCESS;
    }
}
