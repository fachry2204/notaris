<?php

namespace App\Http\Controllers;

use App\Services\AttendanceSettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AttendanceController extends Controller
{
    use \App\Http\Controllers\Concerns\NotifiesManagers;

    private const MAX_GPS_ACCURACY_METERS = 25;
    // PC/laptop tidak punya chip GPS; lokasi browser dari Wi-Fi/IP biasanya meleset 50-300 m.
    private const MAX_DESKTOP_ACCURACY_METERS = 300;

    public function index(Request $request)
    {
        $lateThreshold = app(\App\Services\AttendanceSettingsService::class)->lateThresholdSeconds();
        $user = $request->session()->get('auth_user');
        $attendanceFilter = in_array($request->query('filter'), ['present', 'late', 'not_checked_out'], true) ? $request->query('filter') : '';
        $range = \App\Support\JobDateRange::fromRequest($request); // rentang tanggal rekap (opsional, maksimal 24 bulan)
        $staff = DB::table('staff')->where('userId', $user['id'])->where('attendance_enabled', true)->first();

        // attendance was created later with utf8mb4_general_ci, while the
        // legacy staff tables use utf8mb4_unicode_ci. Collate both operands so
        // MySQL can perform the join (including the pagination count query).
        $query = DB::table('attendance as a')
            ->leftJoin('staff as s', function ($join) {
                $join->on(
                    DB::raw('s.id COLLATE utf8mb4_unicode_ci'),
                    '=',
                    DB::raw('a.staffId COLLATE utf8mb4_unicode_ci')
                );
            })
            ->leftJoin('user as u', 'u.id', '=', 's.userId')
            ->leftJoinSub(DB::table('overtime_requests')->where('status', 'APPROVED')->whereNotNull('end_at')->select('user_id', 'date')->selectRaw('SUM(minutes) as accepted_minutes')->groupBy('user_id', 'date'), 'ot', function ($join) {
                $join->on(DB::raw('ot.user_id COLLATE utf8mb4_unicode_ci'), '=', DB::raw('s.userId COLLATE utf8mb4_unicode_ci'))->whereRaw('ot.date = DATE(a.date)');
            })
            ->where('s.attendance_enabled', true)
            ->select('a.*', 'u.fullName as staffName')
            ->selectRaw('COALESCE(ot.accepted_minutes, 0) as overtimeMinutes')
            ->selectRaw('CASE WHEN TIME_TO_SEC(TIME(a.checkIn)) > ? THEN 1 ELSE 0 END as isLate', [$lateThreshold])
            ->orderByDesc('a.date')
            ->orderByDesc('a.checkIn')
            ->orderByDesc('a.createdAt')->orderByDesc('a.id');

        if (! in_array($user['role'], ['ADMINISTRATOR', 'PIMPINAN'], true)) {
            if ($staff) {
                $query->where('a.staffId', $staff->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        // Tanpa rentang dan tanpa filter kartu: tampilkan bulan ini (tanggal 1 sampai hari ini).
        $listRange = $range->start || $attendanceFilter ? $range : new \App\Support\JobDateRange(today()->startOfMonth(), today()->endOfDay());
        if ($listRange->start && $listRange->end) {
            $listRange->apply($query, 'a.date');
        }

        if (in_array($user['role'], ['ADMINISTRATOR', 'PIMPINAN'], true) && $attendanceFilter) {
            // Filter kartu statistik berlaku untuk hari ini, kecuali rentang tanggal dipilih.
            if (! ($range->start && $range->end)) $query->whereDate('a.date', today());
            if ($attendanceFilter === 'present') $query->where('a.status', 'Hadir');
            if ($attendanceFilter === 'late') $query->whereRaw('TIME_TO_SEC(TIME(a.checkIn)) > ?', [$lateThreshold]);
            if ($attendanceFilter === 'not_checked_out') $query->whereNull('a.checkOut');
        }

        $search = mb_substr(trim((string) $request->query('search')), 0, 200);
        if ($search !== '') $query->where('u.fullName', 'like', '%'.$search.'%');

        $today = $staff
            ? DB::table('attendance')->where('staffId', $staff->id)->whereDate('date', today())->first()
            : null;

        $isManager = in_array($user['role'], ['ADMINISTRATOR', 'PIMPINAN'], true);
        $personalStats = null;
        if (! $isManager && $staff) {
            $start = now()->startOfMonth()->startOfDay();
            if (! empty($staff->join_date ?? $staff->createdAt)) {
                $created = \Illuminate\Support\Carbon::parse($staff->join_date ?? $staff->createdAt)->startOfDay();
                if ($created->gt($start)) $start = $created;
            }
            $records = DB::table('attendance')->where('staffId', $staff->id)->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', today()->toDateString())->get(['date', 'status', 'checkIn']);
            $present = $records->filter(fn ($row) => $row->checkIn)->map(fn ($row) => substr((string) $row->date, 0, 10))->unique();
            $leave = $records->filter(fn ($row) => in_array(mb_strtolower(trim((string) $row->status)), ['izin', 'sakit'], true))->map(fn ($row) => substr((string) $row->date, 0, 10))->unique();
            $known = $present->merge($leave)->unique()->all();
            $missing = 0;
            for ($day = $start->copy(); $day->lt(today()); $day->addDay()) {
                if ($day->isWeekday() && ! in_array($day->toDateString(), $known, true)) $missing++;
            }
            $personalStats = ['present' => $present->count(), 'missing' => $missing, 'leave' => $leave->count(), 'period' => now()->locale('id')->translatedFormat('F Y')];
        }

        $eligibleStaffIds = DB::table('staff')->where('attendance_enabled', true)->pluck('id');

        return Inertia::render('Attendance/Index', [
            'activeOvertime' => DB::table('overtime_requests')->where('user_id', $user['id'])->where('status', 'ACTIVE')->first(),
            'records' => $query->paginate(20)->withQueryString()->through(function ($row) use ($lateThreshold) {
                $row->overtimeMinutes = (int)$row->overtimeMinutes;
                $row->isLate = (bool)$row->isLate;
                // Menit terlambat dihitung dari jam masuk (HH:MM:SS dari checkIn lokal) dibanding batas masuk + toleransi.
                $row->lateMinutes = 0;
                if ($row->checkIn) {
                    [$h, $m, $sec] = array_map('intval', explode(':', substr((string) $row->checkIn, 11, 8)));
                    $secondsIn = $h * 3600 + $m * 60 + $sec;
                    $row->lateMinutes = $secondsIn > $lateThreshold ? intdiv($secondsIn - $lateThreshold, 60) : 0;
                }
                $row->displayStatus = in_array($row->status ?? 'Hadir', ['Hadir', 'Hadir Terlambat'], true)
                    ? ($row->isLate ? 'Hadir Terlambat' : 'Hadir') : $row->status;
                return $row;
            }),
            'attendanceFilter' => $attendanceFilter,
            'dateRange' => $listRange->filters(),
            'search' => $search,
            'today' => $today,
            'hasStaff' => (bool) $staff,
            'isManager' => $isManager,
            'personalStats' => $personalStats,
            'stats' => $range->start && $range->end
                ? [...$this->rangeStats($range, $eligibleStaffIds, $lateThreshold), 'totalStaff' => $eligibleStaffIds->count(), 'mode' => 'range']
                : [
                    'present' => DB::table('attendance')->whereIn('staffId', $eligibleStaffIds)->whereDate('date', today())->where('status', 'Hadir')->count(),
                    'late' => DB::table('attendance')->whereIn('staffId', $eligibleStaffIds)->whereDate('date', today())->whereRaw('TIME_TO_SEC(TIME(checkIn)) > ?', [$lateThreshold])->count(),
                    'notCheckedOut' => DB::table('attendance')->whereIn('staffId', $eligibleStaffIds)->whereDate('date', today())->whereNull('checkOut')->count(),
                    'absent' => max(0, $eligibleStaffIds->count() - DB::table('attendance')->whereIn('staffId', $eligibleStaffIds)->whereDate('date', today())->whereNotNull('checkIn')->distinct()->count('staffId')),
                    'totalStaff' => $eligibleStaffIds->count(),
                    'mode' => 'today',
                ],
        ]);
    }

    /**
     * Statistik untuk rentang tanggal: hari hadir, terlambat, tanpa check-out, dan hari kerja tanpa check-in
     * (dihitung per pegawai sejak tanggal bergabung, hanya pada hari kerja dan sampai hari ini; izin/sakit tidak dihitung absen).
     *
     * @return array{present: int, late: int, notCheckedOut: int, absent: int}
     */
    private function rangeStats(\App\Support\JobDateRange $range, \Illuminate\Support\Collection $staffIds, int $lateThreshold): array
    {
        $records = DB::table('attendance')->whereIn('staffId', $staffIds)->whereBetween('date', [$range->start, $range->end])->get(['staffId', 'date', 'checkIn', 'checkOut', 'status']);
        $checkedIn = $records->filter(fn ($row) => ! empty($row->checkIn));
        $late = $checkedIn->filter(function ($row) use ($lateThreshold) {
            [$h, $m, $sec] = array_map('intval', explode(':', substr((string) $row->checkIn, 11, 8)));
            return $h * 3600 + $m * 60 + $sec > $lateThreshold;
        })->count();

        $known = [];
        foreach ($records as $row) {
            if (! empty($row->checkIn) || in_array(mb_strtolower(trim((string) $row->status)), ['izin', 'sakit'], true)) {
                $known[$row->staffId][substr((string) $row->date, 0, 10)] = true;
            }
        }
        $workdays = app(\App\Services\AttendanceAlertService::class)->workdays();
        $last = $range->end->copy()->min(today()->endOfDay());
        $joined = DB::table('staff')->whereIn('id', $staffIds)->selectRaw('id, COALESCE(join_date, DATE(createdAt)) as joined, leave_date')->get()->keyBy('id');
        $holidays = app(\App\Services\HolidayService::class)->between($range->start->copy()->startOfDay(), $last);
        $forced = app(\App\Services\HolidayService::class)->forcedWork($range->start->copy()->startOfDay(), $last);
        $absent = 0;
        foreach ($staffIds as $id) {
            $from = $range->start->copy()->startOfDay();
            $created = ! empty($joined[$id]->joined) ? \Illuminate\Support\Carbon::parse($joined[$id]->joined)->startOfDay() : null;
            if ($created && $created->gt($from)) $from = $created;
            $until = ! empty($joined[$id]->leave_date) ? $last->copy()->min(\Illuminate\Support\Carbon::parse($joined[$id]->leave_date)->endOfDay()) : $last; // setelah tanggal keluar tidak dihitung tidak masuk
            for ($day = $from->copy(); $day->lte($until); $day->addDay()) {
                if ((in_array($day->dayOfWeekIso, $workdays, true) || isset($forced[$day->toDateString()])) && ! isset($holidays[$day->toDateString()]) && ! isset($known[$id][$day->toDateString()])) $absent++;
            }
        }

        return ['present' => $checkedIn->count(), 'late' => $late, 'notCheckedOut' => $checkedIn->filter(fn ($row) => empty($row->checkOut))->count(), 'absent' => $absent];
    }

    public function checkIn(Request $request)
    {
        $user = $request->session()->get('auth_user');
        $staff = DB::table('staff')->where('userId', $user['id'])->where('attendance_enabled', true)->first();
        $today = $staff ? DB::table('attendance')->where('staffId', $staff->id)->whereDate('date', today())->first() : null;
        $activeOvertime = DB::table('overtime_requests')->where('user_id', $user['id'])->where('status', 'ACTIVE')->first();
        $overtimeAction = in_array($request->query('action'), ['overtime-start', 'overtime-finish'], true) ? $request->query('action') : null;
        return Inertia::render('Attendance/CheckIn', ['attendanceDisabled' => ! $staff && DB::table('staff')->where('userId', $user['id'])->where('attendance_enabled', false)->exists(), 'activeOvertime'=>$activeOvertime, 'overtimeAction'=>$overtimeAction, 'attendanceSettings'=>app(\App\Services\AttendanceSettingsService::class)->read(), 'today' => $today, 'hasStaff' => (bool) $staff, 'checkoutRequested' => $request->query('action') === 'checkout' && (bool) ($today?->checkIn) && ! $today?->checkOut]);
    }

    public function report(Request $request)
    {
        $month = $request->query('month', now()->format('Y-m'));
        $rows = DB::table('staff as s')->where('s.attendance_enabled', true)->join('user as u','u.id','=','s.userId')->leftJoin('attendance as a', function ($join) use ($month) {
            $join->on(DB::raw('a.staffId COLLATE utf8mb4_unicode_ci'),'=',DB::raw('s.id COLLATE utf8mb4_unicode_ci'))->whereRaw("DATE_FORMAT(a.date, '%Y-%m') = ?", [$month]);
        })->select('u.id','u.fullName','u.role')->selectRaw('COUNT(a.id) as presentDays, SUM(CASE WHEN TIME_TO_SEC(TIME(a.checkIn)) > ? THEN 1 ELSE 0 END) as lateDays, SUM(CASE WHEN a.checkOut IS NULL AND a.id IS NOT NULL THEN 1 ELSE 0 END) as incompleteDays', [app(\App\Services\AttendanceSettingsService::class)->lateThresholdSeconds()])->groupBy('u.id','u.fullName','u.role')->orderBy('u.fullName')->get();
        return Inertia::render('Attendance/Report', compact('rows','month'));
    }

    public function reverseGeocode(Request $request)
    {
        $coordinates = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);
        $latitude = round((float) $coordinates['latitude'], 5);
        $longitude = round((float) $coordinates['longitude'], 5);

        // Di area kantor: pakai alamat kantor dari Pengaturan, tanpa layanan luar yang sering lambat/dibatasi.
        $settings = app(AttendanceSettingsService::class)->read();
        $officeDistance = app(AttendanceSettingsService::class)->officeDistance($settings, $latitude, $longitude);
        if ($officeDistance !== null && $officeDistance <= (float) $settings['office_radius_meters'] + 100) {
            $general = json_decode((string) DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true)['general'] ?? [];
            $officeAddress = trim(preg_replace('/\s*\R\s*/', ', ', (string) ($general['officeAddress'] ?? '')));
            if ($officeAddress !== '') {
                return response()->json(['address' => Str::limit($officeAddress, 255, '')]);
            }
        }

        // Dibulatkan ke ~11 m agar titik yang berdekatan memakai hasil yang sama.
        $cacheKey = 'attendance-address:'.round($latitude, 4).':'.round($longitude, 4);

        // A cache permission error must not prevent an address lookup.
        try {
            $address = Cache::store('file')->get($cacheKey);
            if (is_string($address) && trim($address) !== '') {
                return response()->json(['address' => $address]);
            }
        } catch (\Throwable $exception) {
            Log::notice('Attendance address cache unavailable.', ['exception' => get_class($exception)]);
        }

        $address = '';
        $failure = null;
        // Nominatim dulu; jika gagal atau kosong, layanan cadangan tanpa kunci API.
        foreach ([
            fn ($client) => trim((string) $client->get((string) config('services.geocoding.url'), [
                'format' => 'jsonv2', 'lat' => $latitude, 'lon' => $longitude, 'zoom' => 18, 'addressdetails' => 1,
            ])->throw()->json('display_name')),
            function ($client) use ($latitude, $longitude) {
                $data = $client->get((string) config('services.geocoding.fallback_url'), [
                    'latitude' => $latitude, 'longitude' => $longitude, 'localityLanguage' => 'id',
                ])->throw()->json();
                $admin = collect($data['localityInfo']['administrative'] ?? [])->sortByDesc('order')->pluck('name');

                return $admin->merge([$data['postcode'] ?? null])->filter()->unique()->implode(', ');
            },
        ] as $lookup) {
            try {
                $client = Http::withHeaders([
                    'User-Agent' => (string) config('services.geocoding.user_agent'),
                    'Accept-Language' => 'id',
                ])->acceptJson()->connectTimeout(3)->timeout(5);
                if (app()->isLocal()) {
                    $client = $client->withoutVerifying();
                }
                $address = Str::limit($lookup($client), 255, '');
                if ($address !== '') break;
            } catch (ConnectionException $exception) {
                $failure = ['Server tidak dapat menghubungi layanan alamat.', 'connection_error'];
                Log::warning('Attendance geocoding connection failed.', ['exception' => get_class($exception)]);
            } catch (RequestException $exception) {
                $failure = ['Layanan alamat sedang tidak tersedia.', 'provider_error'];
                Log::warning('Attendance geocoding provider returned an error.', ['status' => $exception->response->status()]);
            } catch (\Throwable $exception) {
                $failure = ['Pencarian alamat gagal.', 'lookup_error'];
                Log::warning('Attendance geocoding failed.', ['exception' => get_class($exception)]);
            }
        }
        if ($address === '' && $failure) {
            return response()->json(['message' => $failure[0], 'code' => $failure[1]], 502);
        }

        if (! $address) {
            return response()->json(['message' => 'Alamat tidak ditemukan untuk titik GPS ini.', 'code' => 'address_not_found'], 404);
        }

        try {
            Cache::store('file')->put($cacheKey, $address, now()->addDays(7));
        } catch (\Throwable $exception) {
            Log::notice('Attendance address cache write failed.', ['exception' => get_class($exception)]);
        }

        return response()->json(['address' => $address]);
    }

    /** Jenis perangkat dari User-Agent: Desktop, Tablet, atau Mobile. Dibaca di server agar tidak bisa dipalsukan dari halaman. */
    public static function deviceType(Request $request): string
    {
        $agent = (string) $request->userAgent();
        if (preg_match('/iPad|Tablet|PlayBook|Silk/i', $agent) || (preg_match('/Android/i', $agent) && ! preg_match('/Mobile/i', $agent))) {
            return 'Tablet';
        }
        if (preg_match('/Mobi|Android|iPhone|iPod|Windows Phone/i', $agent)) {
            return 'Mobile';
        }

        return 'Desktop';
    }

    public function submit(Request $request)
    {
        $user = $request->session()->get('auth_user');
        $staff = DB::table('staff')->where('userId', $user['id'])->where('attendance_enabled', true)->first();
        abort_unless($staff, 422, 'Akun tidak terdaftar dalam absensi.');

        $data = $request->validate([
            'attendanceAction' => 'required|in:checkin,checkout,overtime-start,overtime-finish',
            'reason' => 'nullable|required_if:attendanceAction,overtime-start|string|min:5|max:2000',
            'workLocationType' => 'required|in:Office,Dinas Luar,WFC,WFH',
            'locationLabel' => 'required|string|max:255',
            'locationSource' => 'nullable|in:gps,manual',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'locationAccuracy' => 'nullable|numeric|min:0|max:1000000',
            'photo' => 'required|image|max:5120',
        ]);
        $settingsService = app(\App\Services\AttendanceSettingsService::class);
        $settings = $settingsService->read();
        $distance = null;
        if ($data['workLocationType'] === 'Office') {
            $distance = $settingsService->officeDistance($settings, (float)$data['latitude'], (float)$data['longitude']);
            if ($distance === null) throw ValidationException::withMessages(['workLocationType'=>'Lokasi kantor belum diatur. Hubungi pimpinan atau admin.']);
            // Desktop: diterima bila lingkaran akurasi masih menyentuh radius kantor (seperti lingkaran biru Google Maps).
            $desktop = self::deviceType($request) === 'Desktop';
            $maxAccuracy = $desktop ? self::MAX_DESKTOP_ACCURACY_METERS : self::MAX_GPS_ACCURACY_METERS;
            $slack = $desktop ? min((float) ($data['locationAccuracy'] ?? 0), self::MAX_DESKTOP_ACCURACY_METERS) : 0;
            if ($distance - $slack > $settings['office_radius_meters']) throw ValidationException::withMessages(['workLocationType'=>'Anda tidak berada di sekitar kantor. Jarak '.round($distance,1).' meter; radius kantor '.$settings['office_radius_meters'].' meter.']);
            // Absen di kantor hanya diterima jika GPS presisi; sinyal kasar bisa mencatat lokasi yang keliru.
            if (! isset($data['locationAccuracy']) || (float) $data['locationAccuracy'] > $maxAccuracy) {
                throw ValidationException::withMessages(['locationAccuracy' => 'Akurasi GPS belum memenuhi syarat (maksimal '.$maxAccuracy.' m). Pindah ke area terbuka lalu coba lagi.']);
            }
        }
        $notificationEvidence = DB::transaction(function () use ($staff, $request, $data, $distance, $settings) {
            if (str_starts_with($data['attendanceAction'], 'overtime-')) DB::table('user')->where('id', $staff->userId)->lockForUpdate()->firstOrFail();
            // Serialize submissions for one employee so a retry cannot turn check-in into check-out.
            $locked = DB::table('staff')->where('id', $staff->id)->lockForUpdate()->first();
            abort_unless($locked && $locked->attendance_enabled, 422, 'Akun tidak terdaftar dalam absensi.');
            if (str_starts_with($data['attendanceAction'], 'overtime-')) {
                abort_unless($request->session()->get('auth_user.source') === 'user', 403);
                $userId = $staff->userId;
                $active = DB::table('overtime_requests')->where('user_id', $userId)->where('status', 'ACTIVE')->lockForUpdate()->first();
                $finish = $data['attendanceAction'] === 'overtime-finish';
                if ((!$finish && $active) || ($finish && !$active)) throw ValidationException::withMessages(['attendanceAction'=>'Status lembur sudah berubah. Muat ulang halaman.']);
                if (!$finish && !DB::table('attendance')->where('staffId', $staff->id)->whereDate('date', today())->whereNotNull('checkIn')->exists()) throw ValidationException::withMessages(['attendanceAction'=>'Silakan absen masuk terlebih dahulu sebelum memulai lembur.']);
                $timestamp = now();
                if (!$finish && DB::table('overtime_requests')->where('user_id', $userId)->whereIn('status', ['PENDING','APPROVED'])->where('end_at', '>', $timestamp)->exists()) throw ValidationException::withMessages(['attendanceAction'=>'Waktu lembur bertumpang tindih dengan pengajuan sebelumnya.']);
                $evidence = ['device'=>self::deviceType($request), 'ip'=>$request->ip(), 'workLocationType'=>$data['workLocationType'], 'locationLabel'=>$data['locationLabel'], 'latitude'=>$data['latitude'], 'longitude'=>$data['longitude'], 'locationAccuracy'=>$data['locationAccuracy'] ?? null, 'submittedAt'=>$timestamp->toIso8601String(), 'photoPath'=>'/'.$request->file('photo')->store('uploads/attendance', 'public_root')];
                if ($distance !== null) $evidence['officeVerification'] = ['distanceMeters'=>round($distance,2), 'radiusMeters'=>$settings['office_radius_meters']];
                if ($finish) {
                    $notes = json_decode($active->attendance_notes ?: '{}', true) ?: [];
                    $notes['finish'] = $evidence;
                    DB::table('overtime_requests')->where('id', $active->id)->update(['end_at'=>$timestamp, 'minutes'=>max(0, (int)floor(\Carbon\Carbon::parse($active->start_at)->diffInMinutes($timestamp))), 'status'=>'PENDING', 'attendance_notes'=>json_encode($notes), 'updated_at'=>$timestamp]);
                } else {
                    DB::table('overtime_requests')->insert(['user_id'=>$userId, 'date'=>$timestamp->toDateString(), 'start_at'=>$timestamp, 'end_at'=>null, 'minutes'=>0, 'reason'=>$data['reason'], 'status'=>'ACTIVE', 'attendance_notes'=>json_encode(['start'=>$evidence]), 'created_at'=>$timestamp, 'updated_at'=>$timestamp]);
                }
                return $evidence;
            }
            $existing = DB::table('attendance')->where('staffId', $staff->id)->whereDate('date', today())->lockForUpdate()->first();
            if ($data['attendanceAction'] === 'checkin' && $existing) {
                throw ValidationException::withMessages(['attendanceAction' => 'Absen masuk hari ini sudah tercatat.']);
            }
            if ($data['attendanceAction'] === 'checkout' && (! $existing || ! $existing->checkIn || $existing->checkOut)) {
                throw ValidationException::withMessages(['attendanceAction' => 'Absen pulang tidak tersedia atau sudah tercatat.']);
            }

            $payload = ['workLocationType' => $data['workLocationType'], 'locationLabel' => $data['locationLabel'], 'locationSource' => $data['locationSource'] ?? 'gps', 'latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'locationAccuracy' => isset($data['locationAccuracy']) ? (float) $data['locationAccuracy'] : null, 'submittedAt' => now()->toIso8601String()];
            if ($distance !== null) $payload['officeVerification'] = ['distanceMeters'=>round($distance,2),'radiusMeters'=>$settings['office_radius_meters'],'latitude'=>$settings['office_latitude'],'longitude'=>$settings['office_longitude']];
            $payload['photoPath'] = '/'.$request->file('photo')->store('uploads/attendance', 'public_root');
            $device = self::deviceType($request);
            $ip = $request->ip();
            $payload['device'] = $device;
            $payload['ip'] = $ip;
            $payload['userAgent'] = mb_substr((string) $request->userAgent(), 0, 255);
            if ($data['attendanceAction'] === 'checkout') {
                $notes = json_decode($existing->notes ?: '{}', true) ?: [];
                $notes['checkOut'] = $payload;
                DB::table('attendance')->where('id', $existing->id)->update(['checkOut' => now(), 'checkOutDevice' => $device, 'checkOutIp' => $ip, 'notes' => json_encode($notes), 'updatedAt' => now()]);
            } else {
                DB::table('attendance')->insert(['id' => 'attendance-'.Str::random(12), 'staffId' => $staff->id, 'date' => now(), 'checkIn' => now(), 'checkInDevice' => $device, 'checkInIp' => $ip, 'status' => 'Hadir', 'notes' => json_encode(['checkIn' => $payload]), 'createdAt' => now(), 'updatedAt' => now()]);
            }
            return $payload;
        });

        $delivery = app(\App\Services\AttendanceNotificationService::class)->send($staff->userId, $data['attendanceAction'], $notificationEvidence);
        $actionLabel = match ($data['attendanceAction']) { 'checkout'=>'absen pulang', 'overtime-start'=>'mulai lembur', 'overtime-finish'=>'selesai lembur', default=>'absen masuk' };
        $threshold = app(\App\Services\AttendanceSettingsService::class)->lateThresholdSeconds();
        $isCheckIn = ! in_array($data['attendanceAction'], ['checkout', 'overtime-start', 'overtime-finish'], true);
        $isWorkday = in_array(now()->dayOfWeekIso, app(\App\Services\AttendanceAlertService::class)->workdays(), true);
        if ($isCheckIn && $isWorkday && now()->secondsSinceMidnight() > $threshold) {
            $this->notifyManagers($request, 'attendance-late', 'Pegawai terlambat masuk', $this->actorName($request).' absen masuk pukul '.now()->format('H:i').' (batas '.\App\Services\AttendanceAlertService::thresholdLabel($threshold).').', route('attendance.index'));
        } else {
            $this->notifyManagers($request, 'attendance', 'Notifikasi absensi', $this->actorName($request).' '.$actionLabel.' pukul '.now()->format('H:i').' ('.$data['workLocationType'].')', route('attendance.index'));
        }

        $message = match ($data['attendanceAction']) {
            'overtime-start' => 'Absen mulai lembur berhasil. Tekan Selesai Lembur saat pekerjaan selesai.',
            'overtime-finish' => 'Absen selesai lembur berhasil. Hasil lembur menunggu pemeriksaan pimpinan.',
            'checkout' => 'Absen pulang berhasil.',
            default => 'Absen masuk berhasil.',
        };
        if ($delivery === 'sent') $message .= ' Konfirmasi WhatsApp dikirim ke nomor Anda.';
        elseif ($delivery === 'missing') $message .= ' WhatsApp belum terkirim: lengkapi nomor HP Indonesia yang valid pada profil Anda.';
        elseif ($delivery === 'failed') $message .= ' WhatsApp belum terkirim karena gangguan pengiriman; absensi tetap tersimpan.';
        return redirect()->route('attendance.checkin')->with('success', $message);
    }

    public function destroy(Request $request, string $id)
    {
        abort_unless(in_array($request->session()->get('auth_user.role'), ['ADMINISTRATOR', 'PIMPINAN']), 403);
        app(\App\Services\TrashService::class)->move('attendance', $id);
        return back()->with('success', 'Absensi dipindahkan ke Trash selama 30 hari.');
    }

    public function update(Request $request, string $id)
    {
        abort_unless(in_array($request->session()->get('auth_user.role'), ['ADMINISTRATOR', 'PIMPINAN']), 403);
        $data=$request->validate(['checkIn'=>'nullable|date','checkOut'=>'nullable|date']);
        if (! empty($data['checkIn']) && ! empty($data['checkOut']) && strtotime($data['checkOut']) < strtotime($data['checkIn'])) {
            return back()->withErrors(['checkOut' => 'Jam check-out tidak boleh lebih awal dari jam masuk.']);
        }
        DB::table('attendance')->where('id',$id)->update([...$data,'updatedAt'=>now()]);
        $this->notifyManagers($request, 'attendance', 'Data absensi diubah', $this->actorName($request).' memperbarui data absensi.', route('attendance.index'));

        return back()->with('success','Data absensi diperbarui.');
    }

    public function manualCheckout(Request $request, string $id)
    {
        abort_unless(in_array($request->session()->get('auth_user.role'), ['ADMINISTRATOR', 'PIMPINAN']), 403);
        $row = DB::table('attendance')->where('id', $id)->first();
        abort_unless($row, 404);
        if (! $row->checkIn || $row->checkOut) return back()->withErrors(['checkOut' => 'Absensi ini tidak bisa di-checkout manual.']);
        $checkOut = substr((string) $row->checkIn, 0, 10).' 17:00:00'; // jam checkout manual otomatis 17.00 pada tanggal masuk
        if (strtotime($checkOut) < strtotime((string) $row->checkIn)) return back()->withErrors(['checkOut' => 'Jam masuk sudah lewat 17.00, ubah jam check-out lewat Edit.']);
        DB::table('attendance')->where('id', $id)->update(['checkOut' => $checkOut, 'updatedAt' => now()]);
        $this->notifyManagers($request, 'attendance', 'Checkout manual absensi', $this->actorName($request).' melakukan checkout manual pukul 17.00.', route('attendance.index'));

        return back()->with('success', 'Karyawan di-checkout manual pukul 17.00.');
    }
}
