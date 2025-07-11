<?php

namespace App\Services\Global\SysLock;

use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class SimpleRoughLock
{
    public const TYPE_CHARGE_SCHEDULES_SMALL_MAKING = 'TYPE_CHARGE_SCHEDULES_MAKING';
    //public const TYPE_CHARGE_SCHEDULES_BULK_MAKING = 'TYPE_CHARGE_SCHEDULES_BULK_MAKING';

    public const TYPE_SMALL_ORDER_CHANGE_STATE = 'TYPE_SMALL_ORDER_CHANGE_STATE';
    public const TYPE_BULK_ORDER_CHANGE_STATE = 'TYPE_BULK_ORDER_CHANGE_STATE';

    // 批量确认出库单 并发锁
    public const TYPE_OUTBOUND_ORDERS_CONFIRM = 'TYPE_OUTBOUND_ORDERS_CONFIRM';

    private static function key($type)
    {
        return Helper::REDIS_KEY_PREFIX . 'LOCKS:SimpleRoughLock:' . $type;
    }

    /**
     * @param $type
     * @param int $timeout
     * @return string
     * @throws \Exception
     */
    public static function forceLock($type, $timeout = 10)
    {
        $key = self::key($type);
        $res = Redis::set($key, date('Y-m-d H:i:s')); //强制上锁
        if ($res) {//设置锁成功
            Redis::expire($key, $timeout);//设置超时时间
            return $key;
        } else {
            Helper::writeLog('debug', 'SimpleRoughLock set lock failed|' . $type);
            throw new \Exception('LOCK FAILED:' . $type);
        }
    }

    /**
     * @param $type
     * @param null $errMsg
     * @throws \Exception
     */
    public static function banByLock($type, $errMsg = null)
    {
        $key = self::key($type);
        if ($r = Redis::get($key)) {
            if (!$errMsg) {
                $errMsg = '系统正在对该功能进行锁定中，请稍后再试。';// @codingStandardsIgnoreLine
            }
            throw new LogicException(
                Helper::trans("exceptions.common.message", [
                    'message' => $errMsg
                ])
            );
        }
    }

    public static function isLockExists($type)
    {
        $key = self::key($type);
        if ($r = Redis::get($key)) {
            return true;
        }
        return false;
    }

    public static function getLockTTL($type)
    {
        $key = self::key($type);
        return Redis::ttl($key);
    }

    public static function delete($type)
    {
        $key = self::key($type);
        Redis::del($key);
    }

    /**
     * 使用 Redis 的 SET 命令的 NX 和 EX 选项来实现锁定
     * @throws LogicException
     */
    public static function banByLockEX($type, $errMsg = null, $ttl = 3600): string
    {
        $key = self::key($type);
        $token = Str::uuid()->toString(); // 作为唯一标识
        $acquired = Redis::command('set', [$key, $token, 'EX', $ttl, 'NX']);
        if (!$acquired) {
            if (!$errMsg) {
                $errMsg = '系统正在对该子任务进行锁定中，请稍后再试。';// @codingStandardsIgnoreLine
            }
            throw new LogicException($errMsg);
        }
        return $token;
    }
}
