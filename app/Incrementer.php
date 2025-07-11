<?php

namespace App;

use App\Jobs\SequenceRecordJob;
use App\Models\SequenceRecord;
use App\Services\Internal\Notify\Feishu;
use App\Helper;
use DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;

class Incrementer
{
    public const REDIS_PREFIX = 'SEQUENCE_';

    public const PAD_LENGTH = 5; //填充长度
    public const MAX_VALUE = 99999; // 最大值
    public const ALERT_VALUE = 80000; // 最大值的的 80% 作为预警值

    public const ACTIVE_DATE = '2025-05-26'; // 生效日期

    /**
     * 序列填充长度
     * @param int $oldLength
     * @return int
     */
    public static function padLength(int $oldLength): int
    {
        // 确保新的长度在 2025年5月26日 周一零点生效，之前保持旧的长度
        $targetDate = Carbon::parse(static::ACTIVE_DATE);
        $now = Carbon::now();
        if ($now->lt($targetDate)) {
            return $oldLength;
        }
        return static::PAD_LENGTH;
    }

    /**
     * 是否飞书预警
     * @param int $value
     * @return bool
     */
    public static function shouldAlert(int $value): bool
    {
        if ($value > static::ALERT_VALUE) {
            return true;
        }
        return false;
    }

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

        if (self::shouldAlert($nextValFromRedis)) {
            // 飞书预警通知
            // @codingStandardsIgnoreLine
            Feishu::sendNotifyText("自增序列超过预警值<br>namespace => {$namespace}<br>value => {$nextValFromRedis}", Feishu::LEVEL_ERROR);
        }
        // Redis 生成序列永远比数据库的最后值要大
        if ($nextValFromRedis <= $lastValFromDB) {
            // 飞书错误通知
            // @codingStandardsIgnoreLine
            Feishu::sendNotifyText("Redis序列生成错误<br> key => " . $namespace . "<br>DB =>  " . $lastValFromDB . "<br>Redis => " . $nextValFromRedis . ", Redis的值比数据库的小 ", Feishu::LEVEL_ERROR);
            throw new \Exception(Helper::trans('incrementer.next-val.sequence-error'));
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
