<?php

namespace App\Traits;

use Godruoyi\Snowflake\RedisSequenceResolver;
use Godruoyi\Snowflake\Snowflake;

trait HasSnowflakePrimary
{
    public static function bootHasSnowflakePrimary()
    {
        static::saving(function ($model) {
            $redis = new \Redis();
            $redis->connect(env('REDIS_HOST', '127.0.0.1'), env('REDIS_PORT',6379));

            $snowflake = new Snowflake;
            $snowflake->setSequenceResolver(new RedisSequenceResolver($redis));

            if (is_null($model->getKey())) {
                $model->setIncrementing(false);
                $keyName    = $model->getKeyName();
                $id         = $snowflake->id();
                $model->setAttribute($keyName, $id);
            }
        });
    }
}
