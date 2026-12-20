<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array CHECKS = [
        'payment_offer_mappings' => ['lic_mapping_destination', "(purpose = 'enrollment' AND plan_id IS NOT NULL AND licensing_package_id IS NULL) OR (purpose = 'licensing' AND plan_id IS NULL AND licensing_package_id IS NOT NULL)"],
        'school_licenses' => ['lic_distinct_schools', "producer_school_id <> licensee_school_id AND state IN ('active', 'suspended')"],
        'licensing_packages' => ['lic_package_conditions', 'quantity > 0 AND quantity <= 10000 AND (validity_days IS NULL OR validity_days > 0) AND ((is_free = 1 AND price_cents = 0 AND checkout_url IS NULL) OR (is_free = 0 AND price_cents > 0 AND checkout_url IS NOT NULL))'],
        'license_credit_units' => ['lic_unit_state', "state IN ('available', 'consumed', 'expired', 'reversed', 'offset')"],
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();
        foreach (self::CHECKS as $table => [$name, $condition]) {
            if ($driver === 'sqlite') {
                $condition = preg_replace('/\b(purpose|plan_id|licensing_package_id|producer_school_id|licensee_school_id|state|quantity|validity_days|is_free|price_cents|checkout_url)\b/', 'NEW.$1', $condition);
                foreach (['INSERT', 'UPDATE'] as $operation) {
                    $trigger = $name.'_'.strtolower($operation);
                    DB::statement("CREATE TRIGGER {$trigger} BEFORE {$operation} ON {$table} WHEN NOT ({$condition}) BEGIN SELECT RAISE(ABORT, 'Invariante de licenciamento'); END");
                }
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        foreach (self::CHECKS as $table => [$name]) {
            if ($driver === 'sqlite') {
                DB::statement("DROP TRIGGER {$name}_insert");
                DB::statement("DROP TRIGGER {$name}_update");
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                $clause = str_contains(DB::connection()->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION), 'MariaDB') ? 'DROP CONSTRAINT' : 'DROP CHECK';
                DB::statement("ALTER TABLE {$table} {$clause} {$name}");
            }
        }
    }
};
