<?php

namespace App\Services;

use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Support\Facades\Cache;

class SnowflakeService
{

    private Snowflake $snowflake;


    public function __construct()
    {
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        $this->snowflake = $snowflake;
    }

    public static function getInstance()
    {
        return resolve(self::class);
    }

    private function __clone()
    {

    }
}
