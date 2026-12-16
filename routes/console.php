<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('outreach:dispatch-next')
    ->everyTwoMinutes()
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command('outreach:reset-daily-quotas')
    ->dailyAt('00:05')
    ->timezone(config('garimpo.timezone', 'America/Cuiaba'));

Schedule::command('outreach:dispatch-followup')
    ->everyFifteenMinutes()
    ->weekdays()
    ->between('08:30', '17:45')
    ->timezone(config('garimpo.timezone', 'America/Cuiaba'))
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('leads:top-up-scrape')
    ->everyThirtyMinutes()
    ->weekdays()
    ->between('08:00', '17:30')
    ->timezone(config('garimpo.timezone', 'America/Cuiaba'))
    ->withoutOverlapping(15)
    ->onOneServer();

Schedule::command('horizon:snapshot')->everyFiveMinutes();
