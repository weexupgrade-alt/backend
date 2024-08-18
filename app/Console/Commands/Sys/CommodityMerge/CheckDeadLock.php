<?php

namespace App\Console\Commands\Sys\CommodityMerge;

use App\CommodityPlan;
use App\Helper;
use App\Services\CommodityMerge\BaseData;
use App\Services\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class CheckDeadLock extends Command
{
    protected $signature = "sys:commodity-merge:check-deal-lock";

    protected $description = '隔一段时间检查产品合并关于业务锁释放的问题，防止过长时间没有进行释放';

    public function handle()
    {
        // 查询产品业务合并表
        CommodityPlan::query()
            ->withTrashed()
            ->get()
            ->each(function ($item) {
               // 查询锁是否存在
                $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$item->from_commodity_id]);
                if (Cache::get($key)) {
                    // 如果锁存在，则查看锁定了多长时间
                    $lockTime = Cache::get($key);
                    $diffInMinutes = now()->diffInMinutes($lockTime);
                    if ($diffInMinutes >= 20) {
                        $sendStr = "产品合并计划：{$item->id}，对应产品ID：{$item->from_commodity_id}，已经锁定了：{$diffInMinutes}分钟，请注意观察";
                        Helper::writeLog('commodity-merge-check', $sendStr);
                        Feishu::sendNotifyText($sendStr, Feishu::LEVEL_ERROR);
                        $this->info($sendStr);
                    }
                }
            });
    }
}
