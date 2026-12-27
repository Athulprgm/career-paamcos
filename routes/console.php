<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('notifications:send-follow-up-reminders')
    ->dailyAt('09:00')
    ->withoutOverlapping();

Schedule::command('mail:send-scheduled-reminders --scheduled')
    ->everyMinute()
    ->withoutOverlapping(30);

Schedule::command('deposits:assess-rd-penalties')
    ->dailyAt('01:00')
    ->withoutOverlapping();
