<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Http\Requests\Home\WarehouseEntries\ShelvesStorageInfoRequest;
use App\InventoryLog;
use App\Services\BackendTask\BTaskWarehouseEntriesDelete;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Inventory\WarehouseManager;
use App\WarehouseEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class WarehouseEntriesController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;

    protected function getResourceQuery()
    {
        return $this->getResourceModel()->query()->where('user_id', \auth()->id());
    }

    protected function getCommodities()
    {
        return Auth::user()->commodities()->withoutDisabled()->get();
    }

    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //目前用户访问列表的时候，默认是草稿
        $currentState = $request->input('state');
        //$currentState = $request->input('state', WarehouseEntry::STATE_DRAFT);
        if (!$currentState || !in_array($currentState, [WarehouseEntry::STATE_DRAFT])) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, $currentState, BTaskWarehouseEntriesDelete::class);
        }
    }

    /**
     * 获取此头程单可上架储位信息
     * @param ShelvesStorageInfoRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws LogicException
     */
    public function shelvesStorageInfo(ShelvesStorageInfoRequest $request, int $id)
    {
        $warehouseEntries = WarehouseEntry::query()->find($id);
        if (empty($warehouseEntries)) {
            throw new LogicException('此头程单不存在');
        }
        $resultData = [];
        $requestData = $request->validated();
        $idAndCount = $requestData['id_and_count'];
        $warehouseId = $warehouseEntries->warehouse_id;
        $warehouseArea = $request->input('warehouse_area', null);

        // 根据本次清点的商品sku和数量计算可上架储位提示信息
        foreach ($idAndCount as $commodityId => $count) {
            $manager = new ShelvesManager($commodityId, $warehouseId, $count, $warehouseArea);
            $resultData[] = $manager->shelvesStorageInfo();
        }

        return $this->response($resultData);
    }
}
