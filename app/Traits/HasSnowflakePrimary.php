<?php

namespace App\Traits;

use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Support\Facades\Cache;

trait HasSnowflakePrimary
{
    public static function bootHasSnowflakePrimary()
    {
        static::saving(function ($model) {
            $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
            $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

            if (is_null($model->getKey())) {
                $model->setIncrementing(false);
                $keyName    = $model->getKeyName();
                $id         = $snowflake->id();
                $model->setAttribute($keyName, $id);
            }
        });
    }
}
