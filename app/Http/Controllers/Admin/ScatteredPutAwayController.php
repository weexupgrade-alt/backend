<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\ScatteredPutAwayController\IndexRequest;
use App\Http\Requests\Admin\ScatteredPutAwayController\ShelvesRequest;
use App\Services\Business\Inventory\Manager\ScatteredShelvesManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\InboundOrder;
use App\InboundOrderBox;
use App\WarehouseStorage;
use Illuminate\Support\Facades\DB;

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
                return $this->response([], Helper::trans('scattered-put-away.index.commodity-not-exist'), 422);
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
    public function shelves(ShelvesRequest $request)
    {
        $res = '';
        $shelvesData = $request->input('shelves_data', null);
        $entryId = $request->input('entry_id', null);
        $boxId = $request->input('box_id', null);
        $isPreprocess = $request->input('is_preprocess', null);

        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        // 这里要看下指定头程箱子上架的情况下，数据是否正确
        // @codingStandardsIgnoreStart
        if ($isPreprocess) {
            $inbound = InboundOrder::query()->where('entryId', $entryId)->first();
            if (!$inbound) {
                throw new LogicException('指定上架的入库单不存在');
            }
            if ($inbound->state == InboundOrder::STATE_DRAFT) {
                throw new LogicException('指定上架的入库单是草稿状态，无法上架');
            }
            if ($inbound->entry_type != InboundOrder::TYPE_EXPRESS) {
                throw new LogicException('只有快递类型头程单可以进行入库单零星上架');
            }
            $box = $inbound->boxes()->where('boxId', $boxId)->first();
            if (!$box) {
                throw new LogicException('指定上架的入库单箱子不存在');
            }
            if (
                !in_array($box->state, [
                    InboundOrderBox::STATE_CHECKED,
                    InboundOrderBox::STATE_STOCKTAKE,
                    InboundOrderBox::STATE_RECEIVED,
                ])
            ) {
                throw new LogicException('指定的入库单箱子状态不正确，请先完成入库单签收操作');
            }
            // 判读一下， 本次需要上架的产品，是否在头程箱子中
            $shelvesCommodityIds = collect($shelvesData)->pluck('commodity_id')->toArray();
            $boxItemCommodityIds = $box->items()->whereIn('commodity_id', $shelvesCommodityIds)->exists();
            if (!$boxItemCommodityIds) {
                throw new LogicException('本次上架的产品，不在指定的头程箱子中');
            }
        }
        // @codingStandardsIgnoreEnd

        try {
            DB::transaction(function () use (
                &$res,
                $storageNumberList,
                $storageManager,
                $warehouseId,
                $shelvesData,
                $isPreprocess,
                $entryId,
                $boxId
            ) {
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
                $res = ScatteredShelvesManager::putAway($shelvesData, $warehouseId, $isPreprocess, $entryId, $boxId);

                // 解除储位锁定
                $storageManager->batchStorageDeleteLock(
                    $storageNumberList,
                    $warehouseId,
                    StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY
                );
            });
        } catch (\Throwable $e) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock(
                $storageNumberList,
                $warehouseId,
                StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY
            );
            // 记录下系统级异常错误信息
            if ($e instanceof \Exception) {
                // @codingStandardsIgnoreLine
                Helper::writeLog('warehouse_3_0_error_info', json_encode(['小包零星上架异常', $e->getMessage(), $e->getTraceAsString()]));
            }
            throw $e;
        }

        return $this->response($res);
    }
}
