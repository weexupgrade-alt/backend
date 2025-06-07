<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Commodity;
use App\Http\Controllers\Traits\WarehouseCommoditiesTrait;
use App\Http\Requests\Admin\WarehouseCommoditiesController\BatchRequest;
use App\Http\Requests\Admin\WarehouseCommoditiesController\IndexRequest;
use App\Http\Requests\Admin\WarehouseCommoditiesController\UpdateContainerRequest;
use App\Services\Business\BusinessEvents\BusinessEventsInventory;
use App\Services\Internal\DataCompass\DataCompassService;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Http\Request;

class WarehouseCommoditiesController extends BaseController
{
    use WarehouseCommoditiesTrait;

    /**
     * Host获取仓库列表接口
     * @param IndexRequest $request
     * @return \Illuminate\Http\JsonResponse
     * @author taiguangyin
     */
    public function index(IndexRequest $request)
    {
        $userId = $request->input('user_id');
        $storageArea = $request->input('storage_area');
        $containerId = $request->input('container_id');
        return $this->getNewIndexList($request, compact('userId', 'storageArea', 'containerId'));
    }


    /**
     * 获取商品库存批次信息
     * @return \Illuminate\Http\JsonResponse
     * @author taiguangyin
     */
    public function batch($id, BatchRequest $request)
    {
        if (empty($id)) {
            return $this->response([], Helper::trans('warehouse-commodities.batch.commodity-id-required'), 400);
        }

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $userId = $request->input('userId');

        $query = WarehouseStorageBoxCommodity::query()
            ->with([
                'box',
                'box.container',
            ])
            ->where('commodity_id', $id)
            ->whereHas('box', function ($query) use ($warehouseId) {
                $query->whereHas('container', function ($query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                });
            });

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $resources = $query
            ->orderBy('mounted_count', 'desc')
            ->orderBy('put_on_at', 'asc')
            ->paginate(request('perPage', 20));

        foreach ($resources as $item) {
            // 计算库龄
            $item->storage_age = $item->putOnDays();
            $item->join_container_id = $item->box->container->join_container_id;
        }

        return $this->response($resources);
    }

    public function containers()
    {
        $commodityId = request('commodity_id');
        if (empty($commodityId)) {
            return $this->response([], Helper::trans('warehouse-commodities.containers.commodity-id-required'), 400);
        }
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        // 获取储位信息
        $containers = WarehouseStorage::query()
            ->where('commodity_id', $commodityId)->where('warehouse_id', $warehouseId)
            ->get()->groupBy('storage_area');
        $data = [
            'container_rack' => isset($containers[Warehouse::AREA_RACK]) ? $containers[Warehouse::AREA_RACK]->first() : null,
            'container_stack' => isset($containers[Warehouse::AREA_STACK]) ? $containers[Warehouse::AREA_STACK] : null,
        ];
        $lockAllContainers[] = ['warehouse_id' => $warehouseId, 'commodity_id' => $commodityId];
        if ($data['container_rack']) {
            $lockAllContainers[] = ['warehouse_id' => $data['container_rack']->warehouse_id, 'storage_area' => Warehouse::AREA_RACK, 'container_id' => $data['container_rack']->container_id];
        }
        if ($data['container_stack']) {
            foreach ($data['container_stack'] as $val) {
                $lockAllContainers[] = ['warehouse_id' => $val->warehouse_id, 'storage_area' => Warehouse::AREA_STACK, 'container_id' => $val->container_id];
            }
        }
        try {
            /**
             * @var DataCompassService $dataCompassService
             */
            $dataCompassService = app(DataCompassService::class);
            //库存锁定总数
            $data['lock_num'] = $dataCompassService->getStorageCommodityInventoryLockNum($lockAllContainers);
            //返回值更新到数组lock_count
            if ($data['container_rack']) {
                $lockKey = $data['container_rack']->warehouse_id . '-' . $data['container_rack']->storage_area . '-' . $data['container_rack']->container_id;
                $data['container_rack']['lock_count'] = $data['lock_num'][$lockKey]['count_total'] ?? 0;
            }
            if ($data['container_stack']) {
                foreach ($data['container_stack'] as $key => $val) {
                    $lockKey = $val->warehouse_id . '-' . $val->storage_area . '-' . $val->container_id;
                    $data['container_stack'][$key]['lock_count'] = $data['lock_num'][$lockKey]['count_total'] ?? 0;
                }
            }
        } catch (\Throwable $e) {
            return $this->response($data);
        }
        return $this->response($data);
    }

    /**
     * 库存锁定详情
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws \App\Exceptions\LogicException
     */
    public function inventoryLockDetails(Request $request)
    {
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        $commodityId = request('commodity_id');
        $storageArea = request('storage_area');
        $containerId = request('container_id');
        if (!$commodityId && (!$storageArea || !$containerId)) {
            return $this->response([], Helper::trans('warehouse-commodities.inventory-lock-details.commodity-or-storage-required'), 400);
        }
        $page = $request->input('page', 1);
        $perPage = $request->input('perPage', 20);
        /**
         * @var DataCompassService $dataCompassService
         */
        $dataCompassService = app(DataCompassService::class);
        $data = $dataCompassService->getInventoryLockDetails($warehouseId, $commodityId, $storageArea, $containerId, $page, $perPage);
        return $this->response($data);
    }

    /**
     * @param $id
     * 修改储位信息，供修改最大容量使用
     */
    public function updateContainer(UpdateContainerRequest $request, $id)
    {
        /** @var WarehouseStorage|null $container */
        $container = WarehouseStorage::query()
            ->find($id);
        if (empty($container)) {
            return $this->response([], Helper::trans('warehouse-commodities.update-container.storage-not-exist'), 400);
        }
        $maxCount = $request->input('maxcount');
        $currentMountedCount = $container->getTotalMountedCountAttribute();
        if ($maxCount < $currentMountedCount) {
            return $this->response([], Helper::trans('warehouse-commodities.update-container.max-count-less-than-current', ['count' => $currentMountedCount]), 400);
        }

        $container->update([
            'maxcount' => $maxCount,
            'is_full' => $currentMountedCount >= $maxCount
        ]);

        // 如果储位被占据，那么修改最大容量后，需要看这个商品是否有某些订单可以由 【超过储位最大容量】变为【等待补货】
        if ($container->commodity != null) {
            BusinessEventsInventory::availableIncreaseEvent(
                $container->commodity->user_id,
                $container->warehouse_id,
                $container->commodity->id,
                0
            );
        }
        return $this->response();
    }
}
