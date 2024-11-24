<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\InventoryException;
use App\Helper;
use App\Http\Requests\Admin\ScatteredPutAwayController\IndexRequest;
use App\InventoryLog;
use App\Services\Inventory\Manager\ScatteredShelvesManager;
use App\Services\Inventory\Manager\WarehouseEntryManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\PutawayWarehouseStorageBatch;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ScatteredPutAwayController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $commit = $request->input('commit');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $flushMessage = null;
        $commodity = null;

        if ($commit) {
            $commodity = Commodity::with([
                'warehouseStorage' => function ($query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                },
            ])
                ->where('barCode', $barCode)
                ->whereHas('warehouses', function ($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId);
                })
                ->first();

            if (!$commodity) {
                return $this->response([], '条码对应商品不存在', 422);
            }

            $commodity['sum_mounted_count'] = $commodity->warehouseMountedCountRealTime($warehouseId);
        }

        return $this->response(compact(
            'flushMessage',
            'commodity',
        ));
    }

    /**
     * 零星上架
     */
    public function shelves(Request $request)
    {
        $res = '';
        // 验证上架数据
        Validator::make(
            $request->all(),
            StorageManager::validateShelvesArray(),
            StorageManager::validateShelvesErrorMessageArray()
        )->validate();
        $shelvesData = $request->input('shelves_data', null);
        if (empty($shelvesData) || !is_array($shelvesData)) {
            return $this->response([], '上架数据不存在，或者格式错误', 400);
        }
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('storage_area', 'container_id')->toArray();
        $storageManager = new StorageManager();
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        try {
            DB::transaction(function () use (&$res, $storageNumberList, $storageManager, $warehouseId, $shelvesData) {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehouseStorage::tryHoldJudge($shelvesData, $warehouseId);
                // 储位排他锁
                $storageManager->exclusiveBatchStorageLock(
                    StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY,
                    0,
                    '',
                    \auth()->id(),
                    $warehouseId,
                    $shelvesData
                );
                // 执行上架，增加库存
                $res = ScatteredShelvesManager::putAway($shelvesData, $warehouseId);

                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY);
            });
        } catch (\Throwable $e) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY);
            // 记录下系统级异常错误信息
            if ($e instanceof \Exception) {
                Helper::writeLog('warehouse_3_0_error_info', json_encode(['小包零星上架异常', $e->getMessage(), $e->getTraceAsString()]));
            }
            throw $e;
        }

        return $this->response($res);
    }

//    public function update($id, Request $request)
//    {
//        $changeMethod = $request->input('change-method');
//        $quantity = $request->input('quantity');
//        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
//
//        $this->validate($request, [
//            'quantity' => 'required|numeric|min:1',
//        ], [
//            'quantity.required' => '请填写数量',
//            'quantity.numeric' => '请填写正确的数量',
//            'quantity.min' => '请填写正确的数量',
//        ]);
//
//        $commodity = Commodity::find($id);
//
//        if (is_null($commodity)) {
//            return $this->response([], '商品不存在', 400);
//        }
//
//        if ($changeMethod == 'add') {
//            $commodity->addCount($quantity, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseId);
//        } elseif ($changeMethod == 'deduce') {
//            // @deprecated 零星下架入口已经不走这里了， 走 app/Http/Controllers/Admin/WarehouseStorageTaskController.php ->createScatterdDeduce
//            try {
//                $commodity->deduceCount($quantity, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseId);
//            } catch (InventoryException $e) {
//                return $this->response([], $e->getMessage(), 400);
//            }
//        }
//
//        return $this->response();
//    }
}
