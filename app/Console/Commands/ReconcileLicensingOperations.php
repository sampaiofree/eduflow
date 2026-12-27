<?php

namespace App\Console\Commands;

use App\Jobs\CopyLicensedCourse;
use App\Jobs\ProcessLicensingOrder;
use App\Jobs\SendLicensingClaim;
use App\Services\LicensingPaymentEvents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileLicensingOperations extends Command
{
    protected $signature = 'eduflow:reconcile-licensing-operations {--event= : Reprocessar explicitamente um evento financeiro persistido}';

    protected $description = 'Retoma importações e efeitos financeiros persistidos que aguardam processamento';

    public function handle(LicensingPaymentEvents $payments): int
    {
        if ($this->option('event') !== null) {
            $eventId = filter_var($this->option('event'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($eventId === false) {
                $this->error('Informe o ID do evento financeiro.');

                return self::FAILURE;
            }
            $payments->reconcileStoredEvent($eventId);

            return self::SUCCESS;
        }
        DB::table('licensing_imports')->where(function ($query): void {
            $query->where(fn ($pending) => $pending->where('state', 'pending')->where('updated_at', '<=', now()->subMinutes(2)))
                ->orWhere(fn ($copying) => $copying->where('state', 'copying')->where('updated_at', '<=', now()->subMinutes(30)));
        })->select('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                CopyLicensedCourse::dispatch($row->id);
            }
        });
        DB::table('licensing_orders')->whereNull('verified_at')->where('claim_state', 'pending')->whereNotNull('buyer_contact')->where('created_at', '<=', now()->subMinutes(2))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('licensing_order_items')->whereColumn('order_id', 'licensing_orders.id')->where('state', 'approved'))
            ->select('id')->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    SendLicensingClaim::dispatch($row->id);
                }
            });
        DB::table('licensing_orders')->where(function ($query): void {
            $query->whereExists(fn ($reversal) => $reversal->selectRaw('1')->from('licensing_order_items')->whereColumn('order_id', 'licensing_orders.id')->where('state', 'reversal_pending'));
            $query->orWhere(function ($verified): void {
                $verified->whereNotNull('verified_at')->whereExists(function ($item): void {
                    $item->selectRaw('1')->from('licensing_order_items')->whereColumn('order_id', 'licensing_orders.id')->where('state', 'approved')
                        ->where(fn ($eligible) => $eligible->whereNotNull('snapshot->partner_policy')
                            ->orWhereNotExists(fn ($license) => $license->selectRaw('1')->from('school_licenses')->whereColumn('offer_id', 'licensing_order_items.offer_id')->whereColumn('licensee_school_id', 'licensing_orders.target_school_id')->where('state', 'suspended')));
                });
            });
        })->select('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                ProcessLicensingOrder::dispatch($row->id);
            }
        });

        return self::SUCCESS;
    }
}
