<?php

namespace Tests\Feature;

use App\Services\BrandingCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BrandingCacheTest extends TestCase
{
    use DatabaseTransactions;

    public function test_shared_legacy_cache_cannot_hide_saved_office_identity(): void
    {
        config(['app.url' => 'http://localhost']);
        url()->forceRootUrl('http://localhost');
        DB::table('app_settings')->updateOrInsert(['settings_key' => 'GLOBAL_APP_SETTINGS'], [
            'id' => 'branding-cache-qa',
            'settings_value' => json_encode([
                'general' => ['officeName' => 'Kantor Uji Cache', 'officeAddress' => "Alamat uji\nBaris kedua"],
                'branding' => ['logoUrl' => '/images/dashboard/nr-gold-logo.png'],
            ]),
            'updated_at' => now(),
        ]);
        Cache::put('app.global-branding', ['officeName' => 'Kantor Notaris', 'officeAddress' => '', 'logoUrl' => null], 600);
        Cache::forget(BrandingCache::key());

        $this->get('/login')->assertInertia(fn ($page) => $page
            ->where('branding.officeName', 'Kantor Uji Cache')
            ->where('branding.officeAddress', "Alamat uji\nBaris kedua")
            ->where('branding.logoUrl', '/images/dashboard/nr-gold-logo.png'));

        Cache::forget(BrandingCache::key());
        Cache::forget('app.global-branding');
    }
}
