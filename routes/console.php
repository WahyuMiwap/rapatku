<?php

use App\Models\Event;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('events:close-expired', function () {
    $closed = Event::closeExpiredEvents();
    $this->info("Menutup {$closed} rapat yang melewati batas 24 jam.");
})->purpose('Tutup otomatis absensi rapat yang melewati 24 jam dan hapus token QR dari cache');

Schedule::command('events:close-expired')->hourly();
