<?php

namespace App\Http\Controllers;

use App\Services\DocumentNumberService;
use App\Services\NotificationGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SettingsController extends Controller
{
    private const KEY = 'GLOBAL_APP_SETTINGS';

    /** Rahasia tidak pernah dikirim ke browser; yang tampil hanya penanda ini bila sudah tersimpan. */
    private const SECRET_MASK = '••••••••••••';
    private const SECRET_FIELDS = [['email', 'appPassword'], ['whatsapp', 'apiToken'], ['gemini', 'apiKey']];

    public function index(DocumentNumberService $numbers)
    {
        return Inertia::render('Settings', [
            'settings' => array_replace_recursive(
                [
                    'documentNumbers' => $numbers->prefixes(),
                    'notificationTemplates' => NotificationGateway::templateDefaults(),
                    'email' => [
                        'enabled' => false,
                        'host' => 'smtp.gmail.com',
                        'port' => 465,
                        'encryption' => 'ssl',
                        'username' => '',
                        'appPassword' => '',
                        'fromAddress' => '',
                        'fromName' => 'Notaris Digital',
                    ],
                    'whatsapp' => [
                        'categories' => NotificationGateway::whatsappCategoryDefaults(),
                        'enabled' => false,
                        'provider' => 'fonnte',
                        'endpointUrl' => 'https://api.fonnte.com/send',
                        'apiToken' => '',
                    ],
                    'gemini' => [
                        'enabled' => false,
                        'model' => config('gemini.default_model'),
                        'apiKey' => '',
                    ],
                    'frontend' => [
                        'loginEyebrow' => 'Notaris Digital',
                        'loginTitle' => 'Selamat datang',
                        'loginSubtitle' => 'Masuk menggunakan akun Anda.',
                        'trackingEyebrow' => 'Notaris Digital',
                        'trackingTitle' => 'Lacak berkas Anda',
                        'trackingSubtitle' => 'Masukkan nomor berkas, nomor HP, atau email untuk melihat status dan progres berkas.',
                        'trackingPlaceholder' => 'Nomor berkas / nomor HP / email',
                    ],
                ],
                $this->maskSecrets($this->read()),
            ),
            'admins' => DB::table('user')
                ->whereIn('role', ['ADMINISTRATOR', 'PIMPINAN'])
                ->select('id', 'fullName', 'username', 'email', 'role', 'isActive')
                ->orderBy('fullName')
                ->get(),
            'initialTab' => request()->routeIs('admin.frontend') ? 'frontend' : 'system',
            'geminiModels' => config('gemini.models'),
        ]);
    }

    public function update(Request $request)
    {
        $current = $this->read();
        $data = $request->validate([
            'general.appName' => 'required|string|max:255',
            'general.officeName' => 'required|string|max:255',
            'general.officeAddress' => 'nullable|string',
            'general.officeMapUrl' => 'nullable|url:http,https|max:2048',
            'general.officeEmail' => 'nullable|email',
            'general.officePhone' => 'nullable|string|max:255',
            'branding.logoUrl' => 'nullable|string|max:500',
            'branding.faviconUrl' => 'nullable|string|max:500',
            'branding.primaryColor' => 'nullable|string|max:30',
            'frontend.loginEyebrow' => 'required|string|max:100',
            'frontend.loginTitle' => 'required|string|max:150',
            'frontend.loginSubtitle' => 'required|string|max:300',
            'frontend.trackingEyebrow' => 'required|string|max:100',
            'frontend.trackingTitle' => 'required|string|max:150',
            'frontend.trackingSubtitle' => 'required|string|max:300',
            'frontend.trackingPlaceholder' => 'required|string|max:150',
            'finance.bankName' => 'nullable|string|max:255',
            'finance.accountNumber' => 'nullable|string|max:255',
            'finance.accountName' => 'nullable|string|max:255',
            'finance.showAccountQuotation' => 'sometimes|boolean',
            'finance.showAccountInvoice' => 'sometimes|boolean',
            'documentNumbers' => 'required|array',
            'documentNumbers.quotation' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z]+$/'],
            'documentNumbers.invoice' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z]+$/'],
            'documentNumbers.badan_hukum' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z]+$/'],
            'documentNumbers.non_badan_hukum' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z]+$/'],
            'documentNumbers.ppat' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z]+$/'],
            'email.enabled' => 'required|boolean',
            'email.host' => 'required_if:email.enabled,true|nullable|string|max:255',
            'email.port' => 'required_if:email.enabled,true|nullable|integer|min:1|max:65535',
            'email.encryption' => 'required_if:email.enabled,true|nullable|in:ssl,tls',
            'email.username' => 'required_if:email.enabled,true|nullable|email|max:255',
            'email.appPassword' => 'required_if:email.enabled,true|nullable|string|max:255',
            'email.fromAddress' => 'required_if:email.enabled,true|nullable|email|max:255',
            'email.fromName' => 'required_if:email.enabled,true|nullable|string|max:255',
            'roles' => 'nullable|array',
            'roles.*.id' => 'required|string|max:100',
            'roles.*.name' => 'required|string|max:100',
            'roles.*.color' => 'nullable|string|max:50',
            'roles.*.permissions' => 'required|array',
            'whatsapp.provider' => 'nullable|string|max:100',
            'whatsapp.enabled' => 'required|boolean',
            'whatsapp.categories' => 'sometimes|array:quotation,invoice,job,attendance',
            'whatsapp.categories.*' => 'required|boolean',
            'whatsapp.endpointUrl' => 'required_if:whatsapp.enabled,true|nullable|url|max:500',
            'whatsapp.apiToken' => 'required_if:whatsapp.enabled,true|nullable|string|max:1000',
            'gemini.enabled' => 'sometimes|boolean',
            'gemini.model' => ['sometimes', 'nullable', \Illuminate\Validation\Rule::in(array_keys(config('gemini.models')))],
            'gemini.apiKey' => 'nullable|string|max:255',
            'notificationTemplates' => 'sometimes|array',
            'notificationTemplates.*.subject' => ['required_with:notificationTemplates', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'notificationTemplates.*.email' => 'required_with:notificationTemplates|string|max:10000',
            'notificationTemplates.*.whatsapp' => 'required_with:notificationTemplates|string|max:10000',
        ]);
        foreach ($data['notificationTemplates'] ?? [] as $type => $templates) {
            $allowed = NotificationGateway::templatePlaceholders()[$type] ?? null;
            if ($allowed === null || ! is_array($templates)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['notificationTemplates' => 'Jenis template tidak dikenal.']);
            }
            foreach ($templates as $field => $template) {
                if (! in_array($field, ['subject', 'email', 'whatsapp'], true) || ! is_string($template)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['notificationTemplates' => 'Format template tidak dikenal.']);
                }
                preg_match_all('/\{([^{}]+)\}/u', $template, $matches);
                if (array_diff($matches[1], $allowed)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["notificationTemplates.$type.$field" => 'Placeholder tidak dikenal atau tidak tersedia untuk jenis notifikasi ini.']);
                }
            }
        }
        $data['documentNumbers'] = collect($data['documentNumbers'])
            ->map(fn (string $prefix) => strtoupper(trim($prefix)))
            ->all();
        // Penanda yang tidak diubah berarti rahasia lama tetap dipakai; kosong berarti dihapus; teks baru menggantikan.
        foreach (self::SECRET_FIELDS as [$section, $key]) {
            if (($data[$section][$key] ?? null) === self::SECRET_MASK) {
                unset($data[$section][$key]);
            }
        }
        $next = array_replace_recursive($current, $data);
        $this->encryptSecrets($next);

        DB::table('app_settings')->updateOrInsert(
            ['settings_key' => self::KEY],
            [
                'id' => 'settings-global',
                'settings_value' => json_encode($next),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
        Cache::forget(\App\Services\BrandingCache::key());

        return back()->with('success', 'Pengaturan disimpan.');
    }

    public function upload(Request $request)
    {
        $request->validate([
            'type' => 'required|in:logo,favicon',
            'file' => 'required|image|max:2048',
        ]);
        $stored = $request->file('file')->store('uploads/settings', 'public_root');
        if (! $stored) {
            return response()->json(['message' => 'Gambar tidak dapat disimpan di server. Periksa izin folder upload.'], 500);
        }

        return response()->json(['url' => '/'.$stored]);
    }

    public function testNotification(Request $request, NotificationGateway $gateway)
    {
        $data = $request->validate([
            'channel' => 'required|in:email,whatsapp',
            'recipient' => $request->input('channel') === 'email'
                ? 'required|email|max:255'
                : ['required', 'string', 'regex:/^\+?[0-9]{8,16}$/'],
        ], ['recipient.regex' => 'Nomor WhatsApp harus terdiri dari 8–16 digit, boleh diawali tanda +.']);

        if (! $gateway->enabledChannels()[$data['channel']]) {
            return response()->json(['message' => 'Aktifkan kanal dan simpan pengaturan sebelum mengirim pesan uji.'], 422);
        }
        try {
            if ($data['channel'] === 'email') {
                $gateway->sendEmail('test', ['clientEmail' => $data['recipient']]);
            } else {
                $gateway->sendWhatsapp('test', ['clientPhone' => $data['recipient']]);
            }
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'Pengiriman gagal. Periksa konfigurasi yang tersimpan dan koneksi layanan, lalu coba lagi.'], 422);
        }
        return response()->json(['message' => 'Permintaan pengiriman diterima. Periksa kotak masuk penerima untuk memastikan pesan telah sampai.']);
    }

    public function testGemini(Request $request, \App\Services\GeminiClient $gemini)
    {
        $data = $request->validate(['apiKey' => 'nullable|string|max:255', 'model' => 'nullable|string|max:100']);
        $key = ($data['apiKey'] ?? '') === self::SECRET_MASK ? null : ($data['apiKey'] ?? null);
        $result = $gemini->check($key, $data['model'] ?? null);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    private function maskSecrets(array $settings): array
    {
        foreach (self::SECRET_FIELDS as [$section, $key]) {
            $settings[$section][$key] = (string) ($settings[$section][$key] ?? '') === '' ? '' : self::SECRET_MASK;
        }

        return $settings;
    }

    private function read(): array
    {
        $row = DB::table('app_settings')->where('settings_key', self::KEY)->first();
        $settings = $row ? json_decode($row->settings_value, true) ?: [] : [];

        foreach ([['email', 'appPassword'], ['whatsapp', 'apiToken'], ['gemini', 'apiKey']] as [$section, $key]) {
            $value = (string) ($settings[$section][$key] ?? '');
            if (str_starts_with($value, 'encrypted:')) {
                try {
                    $settings[$section][$key] = Crypt::decryptString(substr($value, 10));
                } catch (\Throwable) {
                    $settings[$section][$key] = '';
                }
            }
        }

        return $settings;
    }

    private function encryptSecrets(array &$settings): void
    {
        foreach ([['email', 'appPassword'], ['whatsapp', 'apiToken'], ['gemini', 'apiKey']] as [$section, $key]) {
            $value = trim((string) ($settings[$section][$key] ?? ''));
            $settings[$section][$key] = $value === ''
                ? ''
                : 'encrypted:'.Crypt::encryptString($value);
        }
    }
}
