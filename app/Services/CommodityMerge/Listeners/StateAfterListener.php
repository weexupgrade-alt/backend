<?php

namespace App\Services\CommodityMerge\Listeners;

use App\CommodityPlan;
use App\Events\StateMachineAfterEvent;
use App\Helper;
use App\Services\CommodityMerge\BaseData;
use App\Services\CommodityMerge\MergeCommodity;

class StateAfterListener
{
    public function __construct()
    {
        // pass
    }

    /**
     * 处理监听事件，涉及到的产品在完成业务之后，进行一个业务检测，检测没问题开始执行下一步的产品变更
     * @param StateMachineAfterEvent $event
     * @return void
     */
    public function handle(StateMachineAfterEvent $event)
    {
        $model = $event->model;
        $modelName = $event->modelName;
        $fromState = $event->fromState;
        $toState = $event->toState;

        // 查看当前业务变动结果状态，是否符合业务完成
        /** @var array $nowBuNode */
        $nowBuNode = BaseData::buStateNode()[$modelName]['finish'] ?? null;
        if (is_null($nowBuNode)) { /** @phpstan-ignore-line */
            return;
        }
        if (in_array($toState, $nowBuNode)) {
            $commodityIds = BaseData::getBuCommodityIds($modelName, $model->id);
            // 查看产品合并表，找到有需要合并的产品来进行最终合并
            CommodityPlan::query()
                ->whereIn('from_commodity_id', $commodityIds)
                ->whereIn('state', [CommodityPlan::STATE_PROCESSING, CommodityPlan::STATE_WAITING_FOR_BUSINESS_END])
                ->get()
                ->each(function ($item) use ($commodityIds, $event) {
                    // 查看现在待处理的产品 有没有现在业务完成的。
                    $toCommodityId = $item->from_commodity_id;
                    if (in_array($toCommodityId, $commodityIds)) {
                        Helper::writeLog('commodity-merge-event-drive', json_encode([
                            'msg' => '【事件驱动产品合并计划运行-业务状态变更】',
                            'modelName' => $event->modelName,
                            'modelId' => $event->model->id,
                            'fromState' => $event->fromState,
                            'toState' => $event->toState,
                            'commodity_id' => $toCommodityId,
                        ]));
                        $mergeManager = new MergeCommodity($item->id, $item);
                        $mergeManager->merge();
                    }
                });
        }
    }
}
