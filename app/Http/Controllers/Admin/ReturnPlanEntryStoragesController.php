<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\ModelLog;
use Illuminate\Http\Request;

class ReturnPlanEntryStoragesController extends BaseController
{
    public function index(Request $request)
    {
        $items = [];
        // ‘客户ID’，‘条码/SKU’，‘跟踪号’，‘储位’，来进行查找。

        $userId = $request->get('user_id', '');
        $entryId = $request->get('entry_id', '');
        $tracking = $request->get('tracking', '');
        $containerId = $request->get('container_id', '');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $commodityTotal = 0;

        if ($request->has('commit')) {
            $query = BulkCommodity::query()
                ->whereHas('warehouses', function ($query) use ($warehouseId) {
                    return $query->where('warehouse_id', $warehouseId);
                })
                ->whereHas('storageItems.box.container', function ($query) use ($warehouseId) {
                    return $query->whereNotNull('user_id')
                        ->where('warehouse_id', $warehouseId)
                        ->orderBy('numeric_container_id', 'ASC');
                });

            if ($userId) {
                $query->where('user_id', $userId);
            }

            if ($entryId) {
                $query->where('SKU', $entryId)->orWhere('barCode', $entryId);
                $commodityTotal = $this->orderCommodityCount($entryId, 'commodity');
            }

            if ($tracking) {
                $query->whereHas('storageItems.box', function ($query) use ($tracking) {
                    return $query->where('tracking_no', 'like', '%' . $tracking . '%');
                });
            }

            if ($containerId) {
                $query->whereHas('storageItems.box.container', function ($query) use ($containerId) {
                    return $query->where('container_id', 'like', '%' . $containerId . '%');
                });
            }

            $items = $query->paginate(20);
        }

        foreach ($items as $k => $item) {
            $storageItems = $item->storagesWithOrderBy($warehouseId);
            $rows = [];
            foreach ($storageItems as $key => $val) {
                $rows[$key]['container_id'] = $val->box->container->container_id;
                $rows[$key]['tracking_no'] = $val->box->tracking_no;
                $rows[$key]['mounted_count'] = $val->mounted_count;
                $rows[$key]['time'] = $val->created_at->format('Y-m-d H:i:s');
            }
            $items[$k]->storageItems = $rows;
        }

        return view('admin.return-plan-entry-storages.index', compact(
            'items',
            'userId',
            'entryId',
            'tracking',
            'containerId',
            'commodityTotal',
            'warehouseId'
        ));
    }

    public function warehouseStorage(Request $request)
    {
        $containerId = $request->get('container_id', '');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $query = BulkStorageBox::whereHas('container', function ($query) use ($warehouseId) {
            return $query->where('warehouse_id', $warehouseId);
        });

        if ($containerId) {
            $query = $query->whereHas('container', function ($query) use ($containerId) {
                return $query->where('container_id', $containerId);
            });
            $trackings = $query->get();
        } else {
            $trackings = $query->paginate(50);
        }

        return view('admin.return-plan-entry-storages.warehouse-storage', compact('trackings', 'containerId', 'warehouseId'));
    }

    public function deletePlan(Request $request)
    {
        $ids = $request->get('ids');
        $ids = explode(",", $ids);

        \DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                $box = BulkStorageBox::find($id);
                $container = $box->container;
                $warehouseId = $container->warehouse_id;

                $items = BulkStorageBoxItem::where('box_id', $id)->get();
                foreach ($items as $item) {
                    $commodity = BulkCommodity::find($item->commodity_id);
                    $beforeCount = $commodity->storageCountByWarehouseId($warehouseId);
                    $afterCount = $commodity->storageCountByWarehouseId($warehouseId) - $item->mounted_count;

                    $container->logs()->save(ModelLog::build('bulk-commodity-storage-change', [
                        'change-type' => 'delete-plan',
                        'container_id' => $container->container_id,
                        'box_id' => $box->id,
                        'box_item_id' => $item->id,
                        'commodity_id' => $item->commodity_id,
                        'count' => $item->mounted_count,
                        'before_count' =>  $beforeCount,
                        'after_count' => $afterCount,
                    ], $warehouseId));

                    $commodity->deduceStorage($item->mounted_count, $warehouseId, [], false);

                    $item->delete();
                }

                // NOTICE: 因之前存在bug导致很多已checked的entryBox处于waiting_check的状态(对业务没啥影响)
                // 所以如果不能用waiting_revert回滚，则尝试直接回滚entry

                // revert 退仓储位tracking 对应的 退仓计划tracking 到waiting_check状态
                if ($box->entryBox) {
                    if ($box->entryBox->canRunEvent('waiting_revert')) {
                        $box->entryBox->runEvent('waiting_revert');
                    } else {
                        $box->entryBox->tryRevertEntry();
                    }
                }

                $box->delete();
                $container->tryRelease();
            }
        });
        return back()->with('message', '删除成功');
    }


    /**
     * 计算未发货订单内商品总数
     * @param $value
     * @param $type
     *
     * @return int|mixed
     */
    private function orderCommodityCount($value, $type)
    {
        $total = 0;
        if ($type == 'commodity') {
            $commodIds = BulkCommodity::where('SKU', $value)->orWhere('barCode', $value)->pluck('id')->toArray();

            $total = BulkOutboundOrderDeliveryItem::whereIn('commodity_id', $commodIds)
                ->whereHas('delivery.order', function ($query) {
                    return $query->where('state', 'waiting_for_ship');
                })
                ->sum('count');
        }

        return $total;
    }
}
