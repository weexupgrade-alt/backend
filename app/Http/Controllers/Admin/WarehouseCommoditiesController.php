<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Http\Controllers\Traits\WarehouseCommoditiesTrait;
use App\Http\Requests\Admin\WarehouseCommoditiesController\BatchRequest;
use App\Http\Requests\Admin\WarehouseCommoditiesController\IndexRequest;
use App\OutboundOrder;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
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
            return $this->response([], '商品ID必传', 400);
        }

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $userId = $request->input('userId');

        $query = WarehousesStorageCommodity::query()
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
            return $this->response([], '商品ID必传', 400);
        }
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        // 获取储位信息
        $containers = WarehousesStorage::query()
            ->where('commodity_id', $commodityId)->where('warehouse_id', $warehouseId)
            ->get()->groupBy('storage_area');
        $data = [
            'container_rack' => isset($containers[Warehouse::AREA_RACK]) ? $containers[Warehouse::AREA_RACK]->first() : null,
            'container_stack' => isset($containers[Warehouse::AREA_STACK]) ? $containers[Warehouse::AREA_STACK] : null,
        ];
        return $this->response($data);
    }

    /**
     * @param $id
     * 修改储位信息，供修改最大容量使用
     */
    public function updateContainer(Request $request, $id)
    {
        $this->validate($request, [
            'maxcount' => 'required|integer',
        ]);
        /** @var WarehousesStorage|null $container */
        $container = WarehousesStorage::query()
            ->withoutGlobalScope(DataTypeScope::class) // 兼容大宗储位
            ->find($id);
        if (empty($container)) {
            return $this->response([], '储位不存在', 400);
        }
        $maxCount = $request->input('maxcount');
        $currentMountedCount = $container->getTotalMountedCountAttribute();
        if ($maxCount < $currentMountedCount) {
            return $this->response([], '最大容量不能小于当前库存:' . $currentMountedCount, 400);
        }

        // 为了保证审计日志类型正确，如果是大宗储位，用大宗 model 重新查询一下
        if ('bulk_commodity' == $container->data_type) {
            $container = BulkWarehouseStorage::query()
                ->find($container->id);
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
                'bulk_commodity' == $container->data_type ? BulkOutboundOrder::class : OutboundOrder::class,
                0
            );
        }
        return $this->response();
    }
}
