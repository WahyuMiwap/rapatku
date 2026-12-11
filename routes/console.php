<?php

use App\Models\Event;
use App\Services\AnnualArchiveService;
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

Artisan::command('archives:maintain', function (AnnualArchiveService $archives) {
    $archives->syncReadyArchives();
    $purged = $archives->purgeDue();
    $this->info("Arsip tahunan disinkronkan; {$purged} arsip melewati masa tenggang dan dihapus permanen.");
})->purpose('Sinkronkan notifikasi arsip tahunan dan hapus data yang melewati masa tenggang');

Schedule::command('events:close-expired')->hourly();
Schedule::command('archives:maintain')
    ->dailyAt('02:00')
    ->timezone('Asia/Jakarta');
