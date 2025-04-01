<?php

namespace App\Services\Global;

use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;

/**
 * @description redis有序集合按过期时间的封装
 */
class SortedSetTimeService
{
    private string $keyName;
    private int $expireSecTime;

    /**
     * @param string $keyName 有序集合KEY
     * @param int $expireSecTime 过期时间单位为秒
     */
    public function __construct(string $keyName, int $expireSecTime)
    {
        $this->keyName = $keyName;
        $this->expireSecTime = $expireSecTime;
    }

    /**
     * 获取 > $timeScore 分值的集合，未指定分值则取出 > 过期时间前的数据。
     * @param int $timeScore
     * @return mixed
     */
    public function getWithScore(int $timeScore = 0): mixed
    {
        if ($timeScore <= 0) {
            $timeScore = Carbon::now()->subSeconds($this->expireSecTime)->unix();
        }
        return Redis::zrevrangebyscore($this->keyName, Carbon::now()->unix(), $timeScore);
    }

    /**
     * 按分值清除掉 <= 分值的集合，未指定分值则默认清除掉 <= 过期时间前的数据。
     * @param int $timeScore
     * @return mixed
     */
    public function delExpire(int $timeScore = 0): mixed
    {
        if ($timeScore <= 0) {
            $timeScore = Carbon::now()->subSeconds($this->expireSecTime)->unix();
        }
        return Redis::zremrangebyscore($this->keyName, 0, $timeScore);
    }

    /**
     * 对指定分新增集合成员并清除 <= 分值的集合，且清除掉过期<= 过期时间前的数据。
     * 未传分值默认新增则写入当前时间戳
     * @param int $timeScore
     * @param array $members
     * @return mixed
     */
    public function addAndDelExpire(array $members, int $timeScore = 0): mixed
    {
        $this->add($members, $timeScore);
        $this->delExpire($timeScore);
        return true;
    }

    /**
     * 获取 > $timeScore 分值的集合 并 清除<= 分值的集合
     * @param int $timeScore
     * @return mixed
     */
    public function getAndDelExpire(int $timeScore = 0): mixed
    {
        $this->delExpire($timeScore);
        return $this->getWithScore($timeScore);
    }

    /**
     * 按分值批量写入到有序集合，未指定分值则使用当前时间戳
     * @param array $members
     * @param int $timeScore
     * @return mixed
     */
    public function add(array $members, int $timeScore = 0)
    {
        if ($timeScore <= 0) {
            $timeScore = Carbon::now()->unix();
        }
        $zAddParams = [$this->keyName];
        foreach ($members as $val) {
            $zAddParams[] = $timeScore;
            $zAddParams[] = $val;
        }
        return call_user_func_array(["Illuminate\Support\Facades\Redis", "zadd"], $zAddParams);
    }
}
