<?php

use App\Services\WelcomeCreditContacts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('welcome_credit_contacts', function (Blueprint $table): void {
            $table->char('contact_key', 64)->primary();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
        });

        DB::table('school_credit_entries as e')
            ->join('schools as s', 's.id', '=', 'e.school_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.actor_id')
            ->where('e.kind', 'welcome')
            ->select('e.id', 'e.school_id', 'e.created_at', 'u.email', 'u.email_verified_at', 'u.whatsapp', 'u.whatsapp_verified_at', 's.whatsapp as support', 's.whatsapp_verified_at as support_verified_at')
            ->chunkById(250, function (Collection $entries): void {
                $rows = [];
                foreach ($entries as $entry) {
                    array_push($rows, ...WelcomeCreditContacts::rows(
                        $entry->school_id,
                        $entry->email_verified_at && $entry->email_verified_at <= $entry->created_at ? $entry->email : null,
                        $entry->whatsapp_verified_at && $entry->whatsapp_verified_at <= $entry->created_at ? $entry->whatsapp : null,
                        $entry->support_verified_at && $entry->support_verified_at <= $entry->created_at ? $entry->support : null,
                    ));
                }
                if ($rows) {
                    DB::table('welcome_credit_contacts')->insertOrIgnore($rows);
                }
            }, 'e.id', 'id');
    }

    public function down(): void
    {
        Schema::dropIfExists('welcome_credit_contacts');
    }
};
