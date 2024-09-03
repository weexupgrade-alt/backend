<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\CommodityMerge\BaseData;
use App\Services\CommodityMerge\CheckBuCommodityStatus;
use App\Services\CommodityMerge\MergeCommodity;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BatchHandleWhiteCommodityPlan extends Command
{
    protected $signature = 'ones:commodity-merge:batch-handle-white-commodity-plan';

    protected $description = '批量执行白名单内产品涉及到的产品合并计划';

    public function handle()
    {
        $whiteData = Helper::readCsv(config_path('commoditymerge/whiteData.csv'));
        $whiteData = collect($whiteData);

        // 拿到from_commodity_id 查询产品合并计划
        $fromCommodityIds = $whiteData->pluck('commodity_id')->unique()->toArray();
        $fromCommodityIds = array_values($fromCommodityIds);

        CommodityPlan::query()
            ->whereIn('from_commodity_id', $fromCommodityIds)
            ->whereIn('state', [CommodityPlan::STATE_DRAFT, CommodityPlan::STATE_PROCESSING, CommodityPlan::STATE_WAITING_FOR_BUSINESS_END])
            ->get()
            ->groupBy('to_commodity_id')
            ->each(function ($items) {
                $plan = $items->first();
                $this->info('开始执行：' . $plan->id . '；SKU：' . $plan->from_SKU);

                $allCommodityPlan = CommodityPlan::query()
                    ->where('to_commodity_id', $plan->to_commodity_id)
                    ->get();
                $nowCommodityPlan = $plan;

                // 如果又已完成情况，则不进行合并
                $processed = $allCommodityPlan->filter(function ($item) {
                    return $item->state == CommodityPlan::STATE_PROCESSED;
                })->count();
                if ($processed >= 1) {
                    $sendStr = $allCommodityPlan->first()->id . ' 合并已经完成，确又推入了队列，已经阻止继续合并，请查明原因';
                    Feishu::sendNotifyText($sendStr, Feishu::LEVEL_WARN, [Feishu::TAG_STORAGE]);
                    Helper::writeLog('commodity-run-merge', $sendStr);
                    throw new LogicException('已经有完成的合并计划了，请检查后再次尝试');
                }

                $allCommodityPlan->each(function ($item) {
                    $item->state = CommodityPlan::STATE_PROCESSING;

                    // 确认时，把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
                    $fromCommodity = $item->fromCommodity;
                    $fromCommodity->unique_commodity_id = $item->to_commodity_id;
                    $fromCommodity->save();
                    $item->save();
                });
                // 推个队列异步任务出去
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
                            $item->state = CommodityPlan::STATE_WAITING_FOR_BUSINESS_END;
                            $item->save();
                            $allCheck = false;
                        }
                    });

                    if (!$allCheck) {
                        // 有业务占据, 等待业务结束
//                        $nowCommodityPlan->refresh();
//                        if ($nowCommodityPlan->state != CommodityPlan::STATE_WAITING_FOR_BUSINESS_END) {
//                            $nowCommodityPlan->state = CommodityPlan::STATE_WAITING_FOR_BUSINESS_END;
//                            $nowCommodityPlan->save();
//                        }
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
                    try {
                        $allCommodityPlan->first()->runMerge();
                    } catch (\Exception $e) {
                        // 出现异常解除锁
                        $allCommodityPlan->pluck('from_commodity_id')->each(function ($commodityId) {
                            $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityId]);
                            Cache::forget($key);
                        });
                        throw $e;
                    }
                });
            });

        $this->info('执行完毕');
    }
}
