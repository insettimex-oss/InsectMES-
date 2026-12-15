<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('mes:backup --prune=14')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('mes:integrations-dispatch --limit=100')->everyMinute()->withoutOverlapping();
Schedule::command('mes:mercadolibre-process --limit=100')->everyMinute()->withoutOverlapping();
