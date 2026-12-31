<?php

namespace App\Services;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WelcomeCreditContacts
{
    /** @return list<string> */
    public static function pending(User $user, School $school): array
    {
        $pending = [];
        if (! $user->email_verified_at || blank($user->email)) {
            $pending[] = 'email';
        }
        if (! $user->whatsapp_verified_at || blank($user->whatsapp)) {
            $pending[] = 'whatsapp';
        }
        if (! $school->whatsapp_verified_at || blank($school->whatsapp)) {
            $pending[] = 'support';
        }

        return $pending;
    }

    public static function reserve(User $user, School $school): void
    {
        if (self::pending($user, $school)) {
            throw ValidationException::withMessages(['document' => 'Confirme o e-mail, o WhatsApp pessoal e o WhatsApp de suporte antes de resgatar os créditos.']);
        }

        $rows = self::rows($school->id, $user->email, $user->whatsapp, $school->whatsapp);
        if (DB::table('welcome_credit_contacts')->insertOrIgnore($rows) !== count($rows)) {
            throw ValidationException::withMessages(['document' => 'Um dos contatos já foi utilizado em outro resgate de boas-vindas.']);
        }
    }

    /** @return list<array{school_id: int, contact_key: string}> */
    public static function rows(int $schoolId, ?string $email, ?string $personal, ?string $support): array
    {
        $secret = config('eduflow.licensing.document_key') ?: config('app.key');
        $contacts = [];
        if (filled($email)) {
            $contacts[] = 'email:'.Str::lower(trim($email));
        }
        foreach ([$personal, $support] as $phone) {
            if (filled($phone)) {
                $contacts[] = 'whatsapp:'.preg_replace('/\D/', '', $phone);
            }
        }

        return array_map(fn (string $contact): array => [
            'school_id' => $schoolId,
            'contact_key' => hash_hmac('sha256', 'welcome-credit-v1:'.$contact, $secret),
        ], array_values(array_unique($contacts)));
    }
}
