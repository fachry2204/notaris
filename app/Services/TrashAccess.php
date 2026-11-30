<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TrashAccess
{
    public static function allowed(Request $request): bool
    {
        if ($request->attributes->has('trash_access')) return (bool) $request->attributes->get('trash_access');
        $actor = $request->session()->get('auth_user', []);
        $allowed = in_array($actor['role'] ?? null, ['ADMINISTRATOR', 'PIMPINAN'], true)
            && in_array($actor['source'] ?? null, ['admin', 'user'], true)
            && !empty($actor['id'])
            && DB::table($actor['source'])->where('id', $actor['id'])->where('isActive', true)->whereIn('role', ['ADMINISTRATOR', 'PIMPINAN'])->exists();
        $request->attributes->set('trash_access', $allowed);
        return $allowed;
    }
}
