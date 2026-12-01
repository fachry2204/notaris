<?php

namespace App\Console\Commands;

use App\Services\AttendanceAlertService;
use Illuminate\Console\Command;

class NotifyAbsentAttendance extends Command
{
    protected $signature = 'attendance:notify-absent';

    protected $description = 'Kirim notifikasi ke admin dan pimpinan tentang pegawai yang belum absen masuk hari ini';

    public function handle(AttendanceAlertService $alerts): int
    {
        $result = $alerts->reportAbsentees(now('Asia/Jakarta'));
        $this->info($result['notified'] ? "Notifikasi dikirim untuk {$result['absent']} pegawai." : 'Tidak ada notifikasi baru.');

        return self::SUCCESS;
    }
}
