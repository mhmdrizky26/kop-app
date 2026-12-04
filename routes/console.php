<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Butuh cron di server: * * * * * php /lokasi/aplikasi/artisan schedule:run
Schedule::command('db:cadangkan')->dailyAt('01:00');
