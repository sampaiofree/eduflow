<?php

namespace App\Jobs;

use App\Services\LeadRegistrationChaitDelivery;
use App\Services\SchoolIntegrationConnections;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendLeadRegistration implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $interestId, public string $eventId) {}

    public function handle(LeadRegistrationChaitDelivery $delivery, SchoolIntegrationConnections $connections): void
    {
        $delivery->send($this->interestId, $this->eventId, $connections);
    }
}
