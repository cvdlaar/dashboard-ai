<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Meet dagelijks de 30/90-dagenchecks van actiepunten die aan de beurt zijn
\Illuminate\Support\Facades\Schedule::command('actions:measure')->dailyAt('07:15');
