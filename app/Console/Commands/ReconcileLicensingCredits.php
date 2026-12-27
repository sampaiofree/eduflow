<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Models\SchoolLicense;
use App\Services\CreditLedger;
use App\Services\LicenseBalance;
use App\Services\SchoolWallet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReconcileLicensingCredits extends Command
{
    protected $signature = 'eduflow:reconcile-licensing-credits';

    protected $description = 'Reconhece expirações e compara o saldo de licenças ao extrato';

    public function handle(CreditLedger $ledger, LicenseBalance $balance): int
    {
        $divergent = false;
        SchoolLicense::query()->chunkById(100, function ($licenses) use ($ledger, $balance, &$divergent): void {
            foreach ($licenses as $license) {
                $ledger->expire($license);
                DB::transaction(function () use ($license, $balance, &$divergent): void {
                    $current = SchoolLicense::lockForUpdate()->findOrFail($license->id);
                    $entries = (int) DB::table('license_credit_entries')->where('license_id', $current->id)->sum('delta');
                    $invalidLots = DB::table('license_credit_lots')->where('license_id', $current->id)->whereRaw('initial_quantity <> (SELECT COUNT(*) FROM license_credit_units WHERE lot_id = license_credit_lots.id)')->exists();
                    $invalidUses = DB::table('license_credit_units')->where('license_id', $current->id)->where('state', 'consumed')->whereNotExists(fn ($query) => $query->selectRaw('1')->from('license_credit_uses')->whereColumn('license_credit_uses.id', 'license_credit_units.current_use_id')->whereColumn('license_credit_uses.unit_id', 'license_credit_units.id')->whereColumn('license_credit_uses.license_id', 'license_credit_units.license_id'))->exists();
                    if ($entries !== $balance->balance($current) || $invalidLots || $invalidUses) {
                        $divergent = true;
                        Log::warning('Divergência no extrato de licenciamento', ['license_id' => $current->id]);
                    }
                });
            }
        });

        School::whereNotNull('partner_since')->select('id')->chunkById(100, function ($schools) use (&$divergent): void {
            foreach ($schools as $school) {
                if (! app(SchoolWallet::class)->reconcile($school->id)) {
                    $divergent = true;
                    Log::warning('Divergência no extrato da escola', ['school_id' => $school->id]);
                }
            }
        });

        return $divergent ? self::FAILURE : self::SUCCESS;
    }
}
