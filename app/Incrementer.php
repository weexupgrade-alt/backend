<?php

namespace App;

use DB;
use Illuminate\Support\Facades\Redis;

class Incrementer
{
    const REDIS_PREFIX = 'SEQUENCE_';

    public static function nextVal($namespace)
    {
        $nextValFromDB = self::nextValFromDB($namespace);
        $nextValFromRedis = self::nextValFromRedis($namespace);
        if ($nextValFromDB != $nextValFromRedis) {
            Helper::writeLog('incrementer-out-sync', "namespace:{$namespace} , db:{$nextValFromDB} != redis:{$nextValFromRedis}");
        }
        return $nextValFromDB;
    }

    public static function nextValFromDB($namespace)
    {
        DB::statement("create sequence if not exists {$namespace}");
        return DB::select("select nextval('{$namespace}')")[0]->nextval;
    }

    public static function nextValFromRedis($namespace)
    {
        return Redis::incr(self::REDIS_PREFIX . $namespace);
    }
}
