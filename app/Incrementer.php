<?php

namespace App;

use App\Jobs\SequenceRecordJob;
use App\Models\SequenceRecord;
use App\Services\Internal\Notify\Feishu;
use DB;
use Illuminate\Support\Facades\Redis;

class Incrementer
{
    const REDIS_PREFIX = 'SEQUENCE_';

    public static function nextVal($namespace)
    {
        // try {
        //     $nextValFromDB = self::nextValFromDB($namespace);
        // } catch (\Exception $e) {
        //     Feishu::sendNotifyText("Postgres序列生成错误：" . $e->getMessage(), Feishu::LEVEL_ERROR);
        // }

        // 查询数据库的最后值
        $lastValFromDB = self::lastValFromDB($namespace);
        // 生成 Redis 序列
        $nextValFromRedis = self::nextValFromRedis($namespace);
        // Redis 生成序列永远比数据库的最后值要大
        if ($nextValFromRedis <= $lastValFromDB) {
            // 飞书错误通知
            Feishu::sendNotifyText("Redis序列生成错误<br> key => " . $namespace . "<br>DB =>  " . $lastValFromDB . "<br>Redis => " . $nextValFromRedis . ", Redis的值比数据库的小 ", Feishu::LEVEL_ERROR);
            throw new \Exception("序列生成错误");
            // 必要时切换为从数据库读取序列并覆盖到 redis 中
            // $nextValFromRedis = self::nextValFromRedis($namespace, $lastValFromDB);
        }

        // 如果 Redis 生成的序列比数据库序列更小，属于异常情况
        // 反之属于正常情况(数据库有事务回滚)
        // if ($nextValFromRedis < $nextValFromDB) {
        //     Helper::writeLog('incrementer-out-sync', "namespace:{$namespace} , db sequence:{$nextValFromDB} , redis:{$nextValFromRedis} , db records: " . $lastValFromDB);
        // }
        SequenceRecordJob::dispatch($namespace, $nextValFromRedis)->onQueue("sequence");
        return $nextValFromRedis;
    }

    public static function nextValFromDB($namespace)
    {
        DB::statement("create sequence if not exists {$namespace}");
        return DB::select("select nextval('{$namespace}')")[0]->nextval;
    }

    public static function lastValFromDB($namespace)
    {
        $record = SequenceRecord::where('key', $namespace)->first();
        return $record ? $record->sequence_value : 0;
    }

    public static function nextValFromRedis($namespace, $restore = null)
    {
        if ($restore) {
            Redis::connection('sequence')->set(self::REDIS_PREFIX . $namespace, $restore);
        }
        return Redis::connection('sequence')->incr(self::REDIS_PREFIX . $namespace);
    }
}
