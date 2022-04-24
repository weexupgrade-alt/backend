<?php

namespace App\Http\Controllers\ReturnPlan;

use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\BulkStorageHistory;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Warehouse;

class IndexController extends Controller
{
    public function index()
    {
        $user = \Auth::user();

        if (!$user->can_use_return_plan) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-inventory-transfer-service"), 422);
        }

        //计算用户已清点退仓计划
        $rpCounts = ReturnPlanEntry::selectRaw("COUNT(*) as count, COUNT(is_truck) FILTER (where is_truck) as is_truck_count")
            ->where('user_id', $user->id)
            ->where('state', 'checked')
            ->get();
        $returnPlansCount = $rpCounts[0]->count;
        $isTruck = $rpCounts[0]->is_truck_count;

        //计算用户已清点在库的产品总数
        $total = ReturnPlanEntry::query()
            ->leftJoin('return_plan_entry_boxes as box', 'box.entry_id', '=', 'return_plan_entries.id')
            ->leftJoin('return_plan_entry_box_items as items', 'items.box_id', '=', 'box.id')
            ->where('return_plan_entries.user_id', $user->id)
            ->where('return_plan_entries.state', 'checked')
            ->count();

        //占用的储位数量
        $storagesCount = BulkWarehouseStorage::where('user_id', $user->id)->count();
        $containers = '目前，您的退仓货物在仓库中占用了' . $storagesCount . '个储位'; //，分别为';
        $detail = '';

        $messages = [
            '目前，我们已收到并清点' . $returnPlansCount . '批次您的退仓货物，其中有' . $isTruck . '批次为卡车运输',
            '目前，系统中已清点' . $total . '件您的退仓货物', //，其中有' . $error . '件因条码问题而不能被直接处理，请查看‘异常货物处理’',
            $containers,
            $detail
        ];

        return $this->response([
            'meta' => compact('user', 'messages')
        ]);
    }

    /*public function index()
    {
        $user = \Auth::user();

        if (!$user->can_use_return_plan) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-inventory-transfer-service"), 422);
        }

        //计算用户已清点退仓计划
        $returnPlans = ReturnPlanEntry::where('state', 'checked')->where('user_id', $user->id)->get();

        $isTruck = ReturnPlanEntry::where('state', 'checked')
            ->where('user_id', $user->id)
            ->where('is_truck', true)
            ->count();

        //计算用户已清点在库的产品总数
        // TODO 临时隐藏掉异常货物与储位数据的统计计算
        $total = 0;
        // $error = 0;
        if (!empty($returnPlans)) {
            foreach ($returnPlans as $plan) {
                $total += $plan->items()->count();
                // $tracking = $plan->getTrackingNumbers();
                // if (!empty($tracking)) {
                //     foreach ($tracking as $item) {
                //         $error += ReturnPlanEntryError::where('state', 'waiting_for_process')
                //             ->where('tracking', $item)
                //             ->count();
                //     }
                // }
            }
        }

        //占用的储位数量及其位置，同时标注‘占用开始日期’，‘免租结束日期’，‘下次扣费日期’，‘储位仓租总金额’
        $storages = BulkWarehouseStorage::where('user_id', $user->id)->get();
        $containers = '目前，您的退仓货物在仓库中占用了' . count($storages) . '个储位'; //，分别为';
        $detail = '';

        // foreach ($storages as $storage) {
        //     // 检查储位是否有库存
        //     $ids = BulkStorageBox::where('container_id', $storage->id)->pluck('id');
        //     $items = BulkStorageBoxItem::whereIn('box_id', $ids)->get();
        //     $count = 0;
        //     foreach ($items as $item) {
        //         if ($item->count >= 0) {
        //             $count = $count + $item->count;
        //         }
        //     }

        //     if ($count > 0) {
        //         $warehouse = Warehouse::find($storage->warehouse_id);
        //         $containers .= $warehouse->code . ' - ' . $storage->container_id . ", ";
        //         //计算‘占用开始日期’，‘免租结束日期’，‘下次扣费日期’，‘储位仓租总金额’
        //         $detail .= $this->storageDetail($warehouse->code, $storage);
        //     }
        // }

        $messages = [
            '目前，我们已收到并清点' . count($returnPlans) . '批次您的退仓货，其中有' . $isTruck . '批次为卡车运输',
            '目前，系统中已清点' . $total . '件您的退仓货物', //，其中有' . $error . '件因条码问题而不能被直接处理，请查看‘异常货物处理’',
            $containers,
            $detail
        ];

        return $this->response([
            'meta' => compact('user', 'messages')
        ]);
    }*/


    private function storageDetail($warehouseCode, $storage)
    {
        $today = Carbon::now();
        $amount = 0;

        if ($storage->storageBoxes()->count() > 0) {
            $startDate = $storage->currentHistory()->held_at;
            $freeDate = $storage->currentHistory()->held_at->addDays(BulkStorageHistory::FREE_DAYS);

            $subDays = $today->diffInDays($startDate);
            $chargeDays = $subDays - BulkStorageHistory::FREE_DAYS;

            if ($chargeDays > 0) {
                while ($chargeDays > 0) {
                    $amount += 15;
                    $chargeDays = $chargeDays - 15;
                }
            }

            $nextDate = $today->addDays(abs($chargeDays))->toDateString();

            return  $warehouseCode . ' - ' . $storage->container_id . '的占用开始日期为' . $startDate . '，免租结束日期为' . $freeDate . '，下次扣费日期为' . $nextDate . '，当前该储位的仓租总金额为' . $amount . "<br />";
        }
    }
}
