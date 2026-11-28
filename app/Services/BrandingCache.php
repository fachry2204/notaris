<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class BrandingCache
{
    public static function key(): string
    {
        $connection = DB::connection();

        return 'app.global-branding.v2.'.hash('sha256', json_encode([
            $connection->getDriverName(),
            $connection->getConfig('host'),
            $connection->getConfig('port'),
            $connection->getDatabaseName(),
        ]));
    }
}
