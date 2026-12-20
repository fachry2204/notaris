<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** PIN persetujuan hapus: pemegangnya Admin, Pimpinan, dan pegawai yang dipilih. */
class DeletePin
{
    public const MANAGERS = ['ADMINISTRATOR', 'PIMPINAN'];

    public function isHolder(?array $user): bool
    {
        if (! $user || empty($user['id'])) return false;
        if (in_array($user['role'] ?? null, self::MANAGERS, true)) return true;

        return ($user['source'] ?? null) === 'user'
            && (bool) DB::table('user')->where('id', $user['id'])->value('canApproveDelete');
    }

    /** Penghapusan oleh pegawai biasa wajib disetujui dengan PIN salah satu pemegang PIN. */
    public function authorize(Request $request): void
    {
        $user = $request->session()->get('auth_user');
        if (! $user || $this->isHolder($user)) return;
        if (! $this->anyPinSet()) {
            throw ValidationException::withMessages(['delete_pin' => 'PIN hapus belum diatur. Minta Admin atau Pimpinan mengatur PIN di menu Profil.']);
        }
        $key = 'delete-pin:'.$user['id'];
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['delete_pin' => 'Terlalu banyak PIN salah. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }
        $pin = (string) $request->header('X-Delete-Pin', '');
        if ($pin === '' || ! $this->verify($pin)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['delete_pin' => $pin === '' ? 'Masukkan PIN hapus dari Admin atau Pimpinan.' : 'PIN salah.']);
        }
        RateLimiter::clear($key);
    }

    public function anyPinSet(): bool
    {
        return $this->holderHashes()->isNotEmpty();
    }

    public function verify(string $pin): bool
    {
        return $this->holderHashes()->contains(fn ($hash) => Hash::check($pin, $hash));
    }

    private function holderHashes()
    {
        return DB::table('admin')->where('isActive', true)->whereNotNull('deletePinHash')->pluck('deletePinHash')
            ->merge(DB::table('user')->where('isActive', true)->whereNotNull('deletePinHash')
                ->where(fn ($q) => $q->whereIn('role', self::MANAGERS)->orWhere('canApproveDelete', true))->pluck('deletePinHash'));
    }
}
