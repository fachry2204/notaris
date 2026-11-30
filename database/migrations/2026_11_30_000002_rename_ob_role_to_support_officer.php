<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mengganti role OB menjadi SUPPORT_OFFICER di tabel user, riwayat pesan WhatsApp,
 * dan daftar role pada pengaturan global.
 */
return new class extends Migration
{
    private const OLD = 'OB';
    private const NEW = 'SUPPORT_OFFICER';

    public function up(): void
    {
        $this->setUserRoleEnum(['ADMINISTRATOR', 'PIMPINAN', 'STAFFADMIN', 'OB', 'SUPPORT_OFFICER']);
        DB::table('user')->where('role', self::OLD)->update(['role' => self::NEW]);
        $this->setUserRoleEnum(['ADMINISTRATOR', 'PIMPINAN', 'STAFFADMIN', 'SUPPORT_OFFICER']);

        $this->renameInMessageLogs(self::OLD, self::NEW);
        $this->renameInSettings(self::OLD, self::NEW, 'Support Officer');
    }

    public function down(): void
    {
        $this->setUserRoleEnum(['ADMINISTRATOR', 'PIMPINAN', 'STAFFADMIN', 'OB', 'SUPPORT_OFFICER']);
        DB::table('user')->where('role', self::NEW)->update(['role' => self::OLD]);
        $this->setUserRoleEnum(['ADMINISTRATOR', 'PIMPINAN', 'STAFFADMIN', 'OB']);

        $this->renameInMessageLogs(self::NEW, self::OLD);
        $this->renameInSettings(self::NEW, self::OLD, 'OB');
    }

    private function setUserRoleEnum(array $values): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('user')) {
            return;
        }

        $list = implode(',', array_map(fn (string $v) => "'{$v}'", $values));
        DB::statement("ALTER TABLE `user` MODIFY `role` ENUM({$list}) NOT NULL DEFAULT 'STAFFADMIN'");
    }

    private function renameInMessageLogs(string $from, string $to): void
    {
        if (! Schema::hasTable('message_logs')) {
            return;
        }

        DB::table('message_logs')->where('recipient_position', $from)->update(['recipient_position' => $to]);
    }

    private function renameInSettings(string $from, string $to, string $label): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        $row = DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->first();
        if (! $row) {
            return;
        }

        $settings = json_decode((string) $row->settings_value, true);
        if (! is_array($settings) || ! isset($settings['roles']) || ! is_array($settings['roles'])) {
            return;
        }

        $changed = false;
        foreach ($settings['roles'] as &$role) {
            if (! is_array($role)) {
                continue;
            }
            foreach (['id', 'key'] as $field) {
                if (($role[$field] ?? null) === $from) {
                    $role[$field] = $to;
                    $changed = true;
                }
            }
            if (($role['id'] ?? null) === $to) {
                $role['name'] = $label;
            }
        }
        unset($role);

        if (! $changed) {
            return;
        }

        DB::table('app_settings')
            ->where('settings_key', 'GLOBAL_APP_SETTINGS')
            ->update(['settings_value' => json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
    }
};
