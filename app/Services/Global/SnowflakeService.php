<?php

namespace App\Services\Global;

use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Support\Facades\Cache;

class SnowflakeService
{
    public Snowflake $snowflake;

    private static string $requestId;


    public function __construct()
    {
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        $this->snowflake = $snowflake;
    }

    public static function getInstance(): self
    {
        return resolve(self::class);
    }

    public function getRequestId()
    {
        if (empty(self::$requestId)) {
            self::$requestId = uniqid(date('YmdHis'));
        }
        return self::$requestId;
    }
}
