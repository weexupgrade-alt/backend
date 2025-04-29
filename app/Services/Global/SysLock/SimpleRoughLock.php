<?php

namespace App\Services\Global\SysLock;

use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Support\Facades\Redis;

class SimpleRoughLock
{
    public const TYPE_CHARGE_SCHEDULES_SMALL_MAKING = 'TYPE_CHARGE_SCHEDULES_MAKING';
    //public const TYPE_CHARGE_SCHEDULES_BULK_MAKING = 'TYPE_CHARGE_SCHEDULES_BULK_MAKING';

    public const TYPE_SMALL_ORDER_CHANGE_STATE = 'TYPE_SMALL_ORDER_CHANGE_STATE';
    public const TYPE_BULK_ORDER_CHANGE_STATE = 'TYPE_BULK_ORDER_CHANGE_STATE';

    private static function key($type)
    {
        return 'LOCKS:SimpleRoughLock:' . $type;
    }

    /**
     * @param $type
     * @param int $timeout
     * @return string
     * @throws \Exception
     */
    public static function forceLock($type, $timeout = 10)
    {
        $key = static::key($type);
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
        $key = static::key($type);
        if ($r = Redis::get($key)) {
            if (!$errMsg) {
                $errMsg = '系统正在对该功能进行锁定中，请稍后再试。';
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
        $key = static::key($type);
        if ($r = Redis::get($key)) {
            return true;
        }
        return false;
    }

    public static function getLockTTL($type)
    {
        $key = static::key($type);
        return Redis::ttl($key);
    }

    public static function delete($type)
    {
        $key = static::key($type);
        Redis::del($key);
    }
}
