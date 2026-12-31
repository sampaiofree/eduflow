<?php

use App\Jobs\PrepareCatalogPages;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('eduflow:prune-files')->daily()->withoutOverlapping();

Schedule::command('eduflow:reconcile-enrollment-notices')->everyMinute()->withoutOverlapping();

Schedule::command('eduflow:reconcile-lead-registration-notices')->everyMinute()->withoutOverlapping();

Schedule::command('eduflow:reconcile-licensing-credits')->hourly()->withoutOverlapping();

Schedule::command('eduflow:reconcile-licensing-operations')->everyMinute()->withoutOverlapping();

Schedule::command('eduflow:prepare-catalog-materials --queue')->everyFiveMinutes()->withoutOverlapping();

if (config('queue.default') === 'database') {
    Schedule::command('queue:work database --queue='.PrepareCatalogPages::QUEUE.' --stop-when-empty --max-time=240 --sleep=1 --no-interaction')
        ->everyMinute()->when(fn (): bool => Queue::connection('database')->size(PrepareCatalogPages::QUEUE) > 0)
        ->withoutOverlapping(10)->runInBackground();
}
