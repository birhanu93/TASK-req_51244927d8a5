<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('obs:evaluate-alerts')->everyFiveMinutes();
Schedule::command('imports:purge')->dailyAt('02:00');
Schedule::command('queue:work --once --timeout=60 --stop-when-empty')->everyMinute()->withoutOverlapping();
