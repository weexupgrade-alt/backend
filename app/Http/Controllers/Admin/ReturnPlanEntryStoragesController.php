<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkWarehouseStorage;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\InventoryLog;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Inventory\Logger\BulkReturnPlanDeleteBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;

class ReturnPlanEntryStoragesController extends BaseController
{
    public function index(Request $request)
    {
        $this->validate($request, [
            'user_id' => 'integer',
        ]);
        $items = [];
        // ‘客户ID’，‘条码/SKU’，‘跟踪号’，‘储位’，来进行查找。

        $userId = $request->input('user_id', null);
        $entryId = $request->input('entry_id', null);
        $tracking = $request->input('tracking', null);
        $containerId = $request->input('container_id', null);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $commodityTotal = 0;

        if ($request->has('commit')) {
            $query = BulkCommodity::query()
                ->whereHas('storageItems.box.container', function ($query) use ($warehouseId) {
                    return $query->whereNotNull('user_id')
                        ->where('warehouse_id', $warehouseId)
                        ->orderBy('numeric_container_id', 'asc');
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

            $items = $query->paginate(request('perPage', 20));
        }

        foreach ($items as $k => $item) {
            $storageItems = BulkWarehouseStorage::getOrderedContainers($item->id, $warehouseId, '-', null, null, true);
            $rows = [];
            foreach ($storageItems as $key => $val) {
                $rows[$key]['container_id'] = $val->storage_container_id;
                $rows[$key]['tracking_no'] = $val->box_tracking_no;
                $rows[$key]['mounted_count'] = $val->mounted_count;
                $rows[$key]['time'] = $val->created_at->format('Y-m-d H:i:s');
            }
            $items[$k]->storageItems = $rows;
        }
        return $this->response(['data' => $items, 'meta' => compact('commodityTotal')]);
    }

    public function warehouseStorage(Request $request)
    {
        $containerId = $request->get('container_id', '');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $query = BulkStorageBox::with(['items.commodity'])->whereHas('container', function ($query) use ($warehouseId) {
            return $query->where('warehouse_id', $warehouseId);
        });

        if ($containerId) {
            $query = $query->whereHas('container', function ($query) use ($containerId) {
                return $query->where('container_id', $containerId);
            });
            $trackings = $query->get();
        } else {
            $trackings = $query->paginate(request('perPage', 20));
        }
        BulkStorageBox::appendOrderProps($trackings);

        return $this->response($trackings);
    }

    public function deletePlan(Request $request)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);

        $ids = $request->get('ids');
        $ids = explode(",", $ids);

        \DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                $box = BulkStorageBox::findOrFail($id);
                //如果已被头程箱子关联，且client已经选择了该头程箱子来创建发货订单，那么就不能被删除
                if (!is_null($box->occupiedByOrder())) {
                    throw new LogicException('The storage box is occupied by an order. ID:' . $box->id);
                }

                /** @var BulkWarehouseStorage $container */
                $container = $box->container;
                $warehouseId = $container->warehouse_id;

                $items = BulkStorageBoxItem::where('box_id', $id)->get();
                foreach ($items as $item) {
                    $commodity = BulkCommodity::find($item->commodity_id);

                    $beforeCount = $commodity->warehouseMountedCountRealTime($warehouseId);
                    if (in_array($container->type, [BulkWarehouseStorage::TYPE_BOX, BulkWarehouseStorage::TYPE_TRUCK])) {
                        $aviableCount = $commodity->availableCount($warehouseId);
                    } else {
                        $aviableCount = $commodity->warehouseTransportMountedCountRealTime($warehouseId);
                    }

                    if ($aviableCount - $item->mounted_count < 0) {
                        throw new LogicException("mounted count greater than warehouse total mounted count.");
                    }

                    $meta = [
                        'change-type' => 'delete-plan',
                        'container_id' => $container->container_id,
                        'box_id' => $box->id,
                        'box_item_id' => $item->id,
                        'commodity_id' => $item->commodity_id,
                        'count' => $item->mounted_count,
                        'before_count' =>  $beforeCount,
                        'after_count' => $beforeCount - $item->mounted_count,
                    ];

                    $params = [
                        'change_method' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE,
                        'meta' => $meta,
                        'warehouse_id' => $warehouseId,
                        'container_id' => $container->id,
                        'container'   =>  $container->container_id,
                        'commodity_id' => $item->commodity_id,
                        'commodity_name' => $commodity->declareChineseName,
                        'commodity_barcode' => $commodity->barCode,
                        'deduce_quantity' => $item->mounted_count,
                        'add_quantity' => 0,
                        'before_quantity' =>  $beforeCount,
                        'after_quantity' => $beforeCount - $item->mounted_count,
                        'user_id' =>  $commodity->user_id,
                    ];
                    $params['event'] = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;
                    $params['meta'] = $meta;

//                    $container->logs()->save(ModelLog::build($params));

                    $logger = new BulkWarehouseInventoryLogger();
                    $logger->setBulkCommodity($commodity);
                    $logger->setWarehouseId($warehouseId);
                    $logger->setMeta($meta);
                    $logger->setDeduceQuantity($item->mounted_count);
                    $logger->setBeforeQuantity($beforeCount);
                    $logger->setContainers($container->container_id);
                    $logger->setContainerId($container->id);
                    $builder = new BulkReturnPlanDeleteBuilder();
                    $builder->setChangedLog($logger);
                    $builder->setOldLog($params);
                    $builder->saveLog();
                    $commodity->deduceWarehouseMountedCount($item->mounted_count, $warehouseId);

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

                //#209 退仓计划删除的储位如果来源于大宗转运头程，在删除时要同时标记对应头程内的箱子为弃用
                $box->disableChainedEntryBoxes();

                $box->delete();
                $container->tryRelease();
            }
        });
        return $this->response();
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
