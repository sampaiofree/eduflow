<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('eduflow:prune-files')->daily()->withoutOverlapping();

Schedule::command('eduflow:reconcile-enrollment-notices')->everyMinute()->withoutOverlapping();

Schedule::command('eduflow:reconcile-lead-registration-notices')->everyMinute()->withoutOverlapping();

Schedule::command('eduflow:reconcile-licensing-credits')->hourly()->withoutOverlapping();

Schedule::command('eduflow:reconcile-licensing-operations')->everyMinute()->withoutOverlapping();
