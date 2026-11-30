<?php

namespace App\Jobs;

use App\Models\Course;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SendMetaLead implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $courseId, public string $pixel, public string $eventId, public int $timestamp, public array $userData) {}

    public function handle(): void
    {
        $course = Course::with('school')->find($this->courseId);
        if (! $course || ($course->meta_pixel_id ?? $course->school->meta_pixel_id) !== $this->pixel) {
            return;
        }

        $token = $course->meta_pixel_id ? $course->meta_access_token : $course->school->meta_access_token;
        if (! $token) {
            return;
        }

        try {
            $response = Http::withToken($token)->timeout(5)->post('https://graph.facebook.com/v25.0/'.$this->pixel.'/events', ['data' => [[
                'event_name' => 'Lead',
                'event_time' => $this->timestamp,
                'event_id' => $this->eventId,
                'action_source' => 'website',
                'event_source_url' => route('public.course', ['school' => $course->school->slug, 'course' => $course->slug]),
                'user_data' => $this->userData,
            ]]]);
        } catch (ConnectionException) {
            throw new RuntimeException('Não foi possível conectar à API de Conversões da Meta.');
        }
        if (! $response->successful() || $response->json('events_received') !== 1) {
            throw new RuntimeException('A Meta não confirmou o recebimento do evento Lead.');
        }
    }
}
