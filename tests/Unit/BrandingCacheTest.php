<?php

namespace Tests\Unit;

use App\Services\BrandingCache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class BrandingCacheTest extends TestCase
{
    public function test_databases_on_the_same_host_have_separate_branding_cache_keys(): void
    {
        $connections = [];
        foreach (['office_database', 'office_test_database'] as $database) {
            $connection = Mockery::mock();
            $connection->shouldReceive('getDriverName')->once()->andReturn('mysql');
            $connection->shouldReceive('getConfig')->with('host')->once()->andReturn('127.0.0.1');
            $connection->shouldReceive('getConfig')->with('port')->once()->andReturn('3306');
            $connection->shouldReceive('getDatabaseName')->once()->andReturn($database);
            $connections[] = $connection;
        }
        DB::shouldReceive('connection')->twice()->andReturn(...$connections);

        $this->assertNotSame(BrandingCache::key(), BrandingCache::key());
    }
}
