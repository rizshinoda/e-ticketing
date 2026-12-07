
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Perintah bawaan Laravel.
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Perhitungan dan finalisasi KPI.
// Berjalan setiap jam pada menit ke-10 waktu Jakarta.
Schedule::command('kpi:recalculate')
    ->hourlyAt(10)
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/kpi-scheduler.log'));
