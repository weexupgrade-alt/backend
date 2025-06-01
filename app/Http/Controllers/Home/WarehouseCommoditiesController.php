<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Helper;
use App\Http\Controllers\Traits\WarehouseCommoditiesTrait;
use App\Http\Requests\Home\WarehouseCommoditiesController\BatchRequest;
use App\Http\Requests\Home\WarehouseCommoditiesController\IndexRequest;
use App\WarehouseStorageBoxCommodity;

class WarehouseCommoditiesController extends BaseController
{
    use WarehouseCommoditiesTrait;

    /**
     * Client获取仓库列表接口
     * @author taiguangyin
     * @param IndexRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(IndexRequest $request)
    {
        $userId = \auth()->id();
        $isUser = true;
        return $this->getNewIndexList($request, compact('userId', 'isUser'));
    }

    /**
     * 获取商品库存批次信息
     * @author taiguangyin
     * @return \Illuminate\Http\JsonResponse
     */
    public function batch($id, BatchRequest $request)
    {
        if (empty($id)) {
            return $this->response([], Helper::trans('warehouse-commodities.batch.commodity-id-required'), 400);
        }

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $resources = WarehouseStorageBoxCommodity::query()
            ->where('commodity_id', $id)
            ->whereHas('box', function ($query) use ($warehouseId) {
                $query->whereHas('container', function ($query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                });
            })
            ->where('user_id', \auth()->id())
            ->orderBy('mounted_count', 'desc')
            ->orderBy('put_on_at', 'asc')
            ->paginate(request('perPage', 20));

        foreach ($resources as $item) {
            // 计算库龄
            $item->storage_age =  $item->putOnDays();
        }

        return $this->response($resources);
    }
}
