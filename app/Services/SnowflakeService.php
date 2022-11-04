<?php

namespace App\Services;

use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Support\Facades\Cache;

class SnowflakeService
{

    private static Snowflake $instance;

    private static $requestId;

    public static function getInstance()
    {
        if (!(self::$instance instanceof Snowflake)) {
            $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
            $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
            self::$instance = $snowflake;
        }
        return self::$instance;
    }

    public static function getRequestId()
    {
        if (empty(self::$requestId)) {
            self::$requestId = self::getInstance()->id();
        }
        return self::$requestId;
    }

    private function __construct()
    {

    }

    private function __clone()
    {

    }
}
