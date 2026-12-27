<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\DB;

Artisan::command('trash:purge', function () {
    $count = 0;
    $failed = 0;
    DB::table('trash_items')->where(fn ($query) => $query->where('expires_at', '<=', now())->orWhereNotNull('purging_at'))->orderBy('id')->chunkById(50, function ($items) use (&$count, &$failed) {
        foreach ($items as $item) {
            try {
                if (app(\App\Services\TrashService::class)->purge($item->id, true)) $count++;
            } catch (\Throwable $exception) {
                report($exception);
                $failed++;
            }
        }
    });
    $this->info("{$count} data kedaluwarsa dihapus permanen dari Trash.");
    if ($failed) {
        $this->error("{$failed} data belum selesai dihapus; akan dicoba kembali pada jadwal berikutnya.");
        return 1;
    }
    return 0;
})->purpose('Menghapus permanen data Trash setelah 30 hari');

Schedule::command('trash:purge')->hourly()->withoutOverlapping(55);
Schedule::command('holidays:sync')->weeklyOn(1, '02:30')->timezone('Asia/Jakarta'); // kalender libur diperbarui seminggu sekali
// Dicek berkala; perintah hanya mengirim laporan setelah batas waktu di Pengaturan Absensi dan sekali per hari.
Schedule::command('attendance:notify-absent')->everyFifteenMinutes()->timezone('Asia/Jakarta');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
