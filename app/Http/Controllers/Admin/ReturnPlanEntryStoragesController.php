<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Http\Requests\Admin\ReturnPlanEntryStoragesController\DeletePlanRequest;
use App\Http\Requests\Admin\ReturnPlanEntryStoragesController\IndexRequest;
use App\Http\Requests\Admin\ReturnPlanEntryStoragesController\WarehouseStorageRequest;
use App\OrderItem;
use App\Services\Business\Inventory\Manager\BulkReturnPlanDeleteManager;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Database\Eloquent\Builder;

class ReturnPlanEntryStoragesController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $this->validate($request, [
            'user_id' => 'integer|nullable',
        ]);
        $items = [];
        // ‘客户ID’，‘条码/SKU’，‘跟踪号’，‘储位’，来进行查找。

        $userId = $request->input('user_id', null);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode', null);
        $tracking = $request->input('tracking', null);
        $containerId = $request->input('container_id', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $commodityTotal = 0;
        $groupByContainer = $request->input('groupByContainer');
        $commodityId = $request->input('commodityId', null);

        if (1 == $groupByContainer) {
            // 获取储位信息
            $containers = WarehouseStorage::query()
                ->where('commodity_id', $commodityId)
                ->where('warehouse_id', $warehouseId)
                ->get()->groupBy('storage_area');
            $data = [
                'container_rack' => isset($containers[Warehouse::AREA_RACK]) ? $containers[Warehouse::AREA_RACK]->first() : null,
                'container_stack' => isset($containers[Warehouse::AREA_STACK]) ? $containers[Warehouse::AREA_STACK] : null,
            ];
            return $this->response($data);
        }

        if ($request->has('commit')) {
            $query = Commodity::query()
                ->whereHas('storageItems.box.container', function ($query) use ($warehouseId) {
                    return $query->whereNotNull('user_id')
                        ->where('warehouse_id', $warehouseId)
                        ->orderBy('numeric_container_id', 'asc');
                });

            if ($userId) {
                $query->where('user_id', $userId);
            }

            if ($multiSkuOrBarCode) {
                $multiSkuOrBarCode = \explode(',', $multiSkuOrBarCode);
                $query = $query->where(function (Builder $query) use ($multiSkuOrBarCode) {
                    $query->whereIn('SKU', $multiSkuOrBarCode)
                        ->orWhereIn('barCode', $multiSkuOrBarCode);
                });
                $commodityTotal = $this->orderCommodityCount($multiSkuOrBarCode, 'commodity');
            }

            if ($tracking) {
                $query->whereHas('storageItems.box', function ($query) use ($tracking) {
                    return $query->where('tracking_no', $tracking);
                });
            }

            if ($containerId) {
                $query->whereHas('storageItems.box.container', function ($query) use ($containerId) {
                    return $query->where('container_id', $containerId)
                        ->orWhere('letter_container_id', $containerId);
                });
            }

            $items = $query->paginate(request('perPage', 20));
        }

        foreach ($items as $k => $item) {
            $storageItems = WarehouseStorage::getOrderedContainers($item->id, $warehouseId, '-', null, null, true);
            $rows = [];
            foreach ($storageItems as $key => $val) {
                $rows[$key]['id'] = $val->box->container->id;
                $rows[$key]['maxcount'] = $val->box->container->maxcount ?? 0;
                $rows[$key]['container_id'] = $val->join_container_id;
                $rows[$key]['tracking_no'] = $val->box_tracking_no;
                $rows[$key]['mounted_count'] = $val->mounted_count;
                $rows[$key]['time'] = $val->created_at->format('Y-m-d H:i:s');
                $rows[$key]['storage_area'] = $val->storage_area;
            }
            $items[$k]->storageItems = $rows;
        }
        return $this->response(['data' => $items, 'meta' => compact('commodityTotal')]);
    }

    public function warehouseStorage(WarehouseStorageRequest $request)
    {
        $containerId = $request->get('container_id', '');
        $storageArea = $request->get('storage_area', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $query = WarehouseStorageBox::with(['items.commodity','container'])->whereHas('container', function ($query) use ($warehouseId) {
            return $query->where('warehouse_id', $warehouseId);
        });

        if ($containerId || $storageArea) {
            $query = $query->whereHas('container', function ($query) use ($containerId, $storageArea) {
                if ($containerId) {
                    $query->where(function ($query) use ($containerId) {
                        $query->where('container_id', $containerId)
                            ->orWhere('letter_container_id', $containerId);
                    });
                }
                if ($storageArea) {
                    $query->where('storage_area', $storageArea);
                }
            });
            $trackings = $query->paginate(request('perPage', 20));
        } else {
            $trackings = $query->paginate(request('perPage', 20));
        }
        WarehouseStorageBox::appendOrderProps($trackings);

        return $this->response($trackings);
    }

    public function deletePlan(DeletePlanRequest $request)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        $ids = $request->get('ids');
        $ids = explode(",", $ids);

        \DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                $box = WarehouseStorageBox::findOrFail($id);
                //如果已被头程箱子关联，且client已经选择了该头程箱子来创建发货订单，那么就不能被删除
                if (!is_null($box->occupiedByOrder())) {
                    throw new LogicException(Helper::trans('return-plan-entry-storages.delete-plan.occupied-by-order', ['id' => $box->id]));
                }

                /** @var WarehouseStorage $container */
                $container = $box->container;
                $warehouseId = $container->warehouse_id;

                $items = WarehouseStorageBoxCommodity::where('box_id', $id)->get();
                /** @var WarehouseStorageBoxCommodity $item */
                foreach ($items as $item) {
                    if (!$container->is_transport) {
                        $aviableCount = $item->commodity->availableCount($warehouseId);
                        $backlogDraftCount = $item->backlogsDraft()->sum('count');
                        if ($backlogDraftCount > 0) {
                            throw new LogicException(Helper::trans('return-plan-entry-storages.delete-plan.locked-inventory', [
                                'tracking_no' => $box->tracking_no,
                                'count' => $backlogDraftCount
                            ]));
                        }
                    } else {
                        $aviableCount = $item->commodity->warehouseTransportMountedCountRealTime($warehouseId);
                    }

                    if ($aviableCount - $item->mounted_count < 0) {
                        throw new LogicException(Helper::trans('return-plan-entry-storages.delete-plan.mounted-count-exceeded'));
                    }
                }

                $inventoryManager = new BulkReturnPlanDeleteManager($box);
                $meta = [
                    'change-type' => 'delete-plan',
                    'container_id' => $container->container_id,
                ];
                $inventoryManager->setMeta($meta);
                $inventoryManager->doInventory();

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
            $commodIds = Commodity::whereIn('SKU', $value)->orWhereIn('barCode', $value)->pluck('id')->toArray();

            $total = OrderItem::whereIn('commodity_id', $commodIds)
                ->whereHas('orderable', function ($query) {
                    return $query->where('state', 'waiting_for_ship');
                })
                ->sum('count');
        }

        return $total;
    }
}
