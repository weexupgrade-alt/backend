<?php

namespace App\Services\Business\Statistics;

use App\Helper;
use App\OutboundOrder;
use App\ReturnPlanEntry;
use App\User;
use App\WarehouseStorage;

class UserIndexLogic
{
    /**
     * 统计用户订单统计信息
     *
     * @param int $userId
     * @return array
     */
    public static function getOrderInfo(int $userId): array
    {
        $state = [OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_WAITING_FOR_SHIP];

        $orders = OutboundOrder::where('user_id', $userId)
            ->whereIn('state', $state)
            ->select(['id', 'state'])
            ->get();

        $waitingForSortCount = $orders->where('state', OutboundOrder::STATE_WAITING_FOR_SORT)->count();
        $waitingForShipCount = $orders->where('state', OutboundOrder::STATE_WAITING_FOR_SHIP)->count();

        $insufficientStockCount = OutboundOrder::where('user_id', $userId)
            ->where('stock_sufficiency', false)
            ->count();

        return compact('waitingForSortCount', 'waitingForShipCount', 'insufficientStockCount');
    }

    /**
     * 获取用户退仓计划统计信息
     *
     * @param User $user
     * @return array
     */
    public static function getReturnPlanInfo(User $user): array
    {
        if (!$user->can_use_return_plan) {
            return ['messages' => []];
        }
        $userId = $user->id;
        //计算用户已清点退仓计划
        $rpCounts = ReturnPlanEntry::selectRaw(
            "COUNT(*) as count, COUNT(is_truck) FILTER (where is_truck) as is_truck_count"
        )
            ->where('user_id', $userId)
            ->where('state', 'checked')
            ->get();
        $returnPlansCount = $rpCounts[0]->count;
        $isTruck = $rpCounts[0]->is_truck_count;

        //计算用户已清点在库的产品总数
        $total = ReturnPlanEntry::query()
            ->leftJoin('return_plan_entry_boxes as box', 'box.entry_id', '=', 'return_plan_entries.id')
            ->leftJoin('return_plan_entry_box_items as items', 'items.box_id', '=', 'box.id')
            ->where('return_plan_entries.user_id', $userId)
            ->where('return_plan_entries.state', 'checked')
            ->count();

        //占用的储位数量
        $storagesCount = WarehouseStorage::where('user_id', $userId)->count();
        $containers = Helper::trans('user-index.return-plan-info.storage-usage', ['count' => $storagesCount]);
        $detail = '';

        $messages = [
            Helper::trans('user-index.return-plan-info.received-checked', ['count' => $returnPlansCount, 'truckCount' => $isTruck]),
            Helper::trans('user-index.return-plan-info.checked-items', ['count' => $total]),
            $containers,
            $detail
        ];

        return compact('messages');
    }
}
