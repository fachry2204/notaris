<?php

namespace App\Console\Commands;

use App\Services\HolidayService;
use Illuminate\Console\Command;

class SyncHolidays extends Command
{
    protected $signature = 'holidays:sync';

    protected $description = 'Perbarui kalender libur nasional dan cuti bersama dari data pemerintah';

    public function handle(HolidayService $holidays): int
    {
        $count = $holidays->sync();
        if ($count < 0) {
            $this->error('Sumber data libur tidak dapat dijangkau; kalender tidak berubah.');
            return self::FAILURE;
        }
        $this->info("{$count} tanggal libur diperbarui.");

        return self::SUCCESS;
    }
}
