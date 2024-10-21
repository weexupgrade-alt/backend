<?php

namespace App\Services\CommodityMerge;

use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\Notify\Feishu;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * @description 产品合并的类，产品计划合并表有合并的意向就使用此类来进行合并
 */
class MergeCommodity
{
    private CommodityPlan|null $commodityPlan;

    public function __construct($commodityPlanId, $commodityPlan = null)
    {
        $this->commodityPlan = $commodityPlan;

        if (is_null($this->commodityPlan)) {
            $this->commodityPlan = CommodityPlan::query()->findOrFail($commodityPlanId);
        }
    }

    /**
     * 主要入口函数，用来进行产品合并的流程
     * 1. 首先查看要合并的产品 是否占据业务流程
     * 2. 如果没有占据业务流程，那么开始锁定产品 进行合并，锁定key 在BaseData类里面
     * 3. 锁定成功后，开始合并产品，产品合并在异步队列内完成，
     * 4. 合并成功后，更新合并计划表状态为已处理
     * @return void
     */
    public function merge()
    {
        $allCommodityPlan = CommodityPlan::query()
            ->where('to_commodity_id', $this->commodityPlan->to_commodity_id)
            ->get();
        $nowCommodityPlan = $this->commodityPlan;
        // 在队列推出去之前， 要看下是否处于扣费期间，扣费时间是 每天的 16:30 - 20:00 , 如果处于扣费期间，则算出来 当前时间距离扣费接受还有多久，推送延时队列
        $nowTime = now();
        $delay = 0;
        if ($nowTime->between('16:30', '20:00')) {
            $delay = $nowTime->diffInMinutes('20:00');
        }

        // 如果又已完成情况，则不进行合并
        $processed = $allCommodityPlan->filter(function ($item) {
            return $item->state == CommodityPlan::STATE_PROCESSED;
        })->count();
        if ($processed >= 1) {
            $sendStr = $allCommodityPlan->first()->id . ' 合并已经完成，确又推入了队列，已经阻止继续合并，请查明原因';
            Feishu::sendNotifyText($sendStr, Feishu::LEVEL_WARN, [Feishu::TAG_STORAGE]);
            Helper::writeLog('commodity-run-merge', $sendStr);
            return;
//            throw new LogicException('已经有完成的合并计划了，请检查后再次尝试');
        }

        $allCommodityPlan->each(function ($item) {
            $item->state = CommodityPlan::STATE_PROCESSING;

            Helper::writeLog('merge_debug', 'planId:' . $item->id);
            Helper::writeLog('merge_debug', 'fromCommodityId:' . $item->from_commodity_id);
            Helper::writeLog('merge_debug', 'toCommodityId:' . $item->to_commodity_id);

            // 确认时，把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
            $fromCommodity = $item->fromCommodity;
            $fromCommodity->unique_commodity_id = $item->to_commodity_id;
            $fromCommodity->save();
            $item->save();
        });
        // 推个队列异步任务出去
        /** @phpstan-ignore-next-line */
        dispatch(function () use ($allCommodityPlan, $nowCommodityPlan) {
            // 这里要看下，可能会出现的并发问题，如果当前产品已经被锁了， 说明正在处理
            CommodityMergeBuCreatedObserver::isCommodityExits($nowCommodityPlan->from_commodity_id);
            DB::transaction(function () use ($allCommodityPlan, $nowCommodityPlan) {
                $isExit = 0;
                $allCommodityPlan->each(function ($item) use (&$isExit) {
                    $item->refresh();
                    if ($item->state == CommodityPlan::STATE_PROCESSED) {
                        $isExit = 1;
                    }
                });
                // 如果有已完成的， 那么就停止进行继续合并
                if ($isExit === 1) {
                    return;
                }

                $allCheck = true;
                // 合并计划可能是多个为一组，如果要进行合并那么要查出来所有的组来进行产品的业务检测
                $allCommodityPlan->each(function ($item) use (&$allCheck) {
                    $item->refresh();
                    if ($item->state != CommodityPlan::STATE_PROCESSING) {
                        $item->state = CommodityPlan::STATE_PROCESSING;
                        $item->save();
                    }

                    // 检测产品占用情况
                    $checkManager = new CheckBuCommodityStatus($item->from_commodity_id);
                    // 如果有业务占据返回 true
                    if ($checkManager->checkAll()) {
                        $allCheck = false;
                    }
                });

                if (!$allCheck) {
                    // 有业务占据, 等待业务结束
                    $nowCommodityPlan->refresh();
                    if ($nowCommodityPlan->state != CommodityPlan::STATE_WAITING_FOR_BUSINESS_END) {
                        $nowCommodityPlan->state = CommodityPlan::STATE_WAITING_FOR_BUSINESS_END;
                        $nowCommodityPlan->save();
                    }
                    return;
                }
                // 第二次检查锁的情况，避免极限情况的并发
                CommodityMergeBuCreatedObserver::isCommodityExits($nowCommodityPlan->from_commodity_id);
                // 没有业务占据，那么开始走合并流程，首先锁定产品
                $allCommodityPlan->pluck('from_commodity_id')->each(function ($commodityId) {
                    $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityId]);
                    Cache::forever($key, now());
                });

                // 拿取其中一个方案开始合并
                $allCommodityPlan->first()->runMerge();
            });
        })->onQueue('commodity_merge')->delay(now()->addMinutes($delay))
            ->catch(function (\Throwable $e) use ($allCommodityPlan) {
                // 任务失败 解除产品锁定，
                $allCommodityPlan->pluck('from_commodity_id')->each(function ($commodityId) {
                    $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityId]);
                    Cache::forget($key);
                });

                // 合并结束，开启相同产品间属性同步修改
                Commodity::$shouldListenToUpdated = true;
                // 记录日志 以及飞书推送错误
                $sendStr = "【产品合并出错】" . PHP_EOL;
                $sendStr .= "产品合并方案ID：{$allCommodityPlan->first()->id}" . PHP_EOL;
                $sendStr .= $e->getMessage() . PHP_EOL;
                $sendStr .= $e->getTraceAsString();
                Helper::writeLog('commodity-run-merge', $sendStr);
                Feishu::sendNotifyText($sendStr, Feishu::LEVEL_ERROR);
            });
    }
}
