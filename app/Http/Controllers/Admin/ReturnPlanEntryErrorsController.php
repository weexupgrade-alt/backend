<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\ReturnPlanEntryErrorsController\ChangeBarcodePutAwayRequest;
use App\Http\Requests\Admin\ReturnPlanEntryErrorsController\IndexRequest;
use App\Http\Requests\Admin\ReturnPlanEntryErrorsController\ShowRequest;
use App\Http\Requests\Admin\ReturnPlanEntryErrorsController\UpdateRequest;
use App\InventoryLog;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\Inventory\Manager\ReturnErrorMatchedManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReturnPlanEntryErrorsController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $queryUserId = $request->input('queryUserId');
        $queryTrackingNo = $request->input('queryTrackingNo');
        $queryDateRange = $request->input('queryDateRange');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        // 精确查询移除时间限制
        $removeTime = false;

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $errorsQuery = ReturnPlanEntryError::query();

        if ($warehouseId) {
            $errorsQuery->join('return_plan_entry_boxes', 'return_plan_entry_errors.tracking', '=', 'return_plan_entry_boxes.trackingNumber')
                ->join('return_plan_entries', 'return_plan_entry_boxes.entry_id', '=', 'return_plan_entries.id')
                ->where('return_plan_entries.warehouse_id', $warehouseId)
                ->whereNull('return_plan_entry_boxes.deleted_at')
                ->whereNull('return_plan_entries.deleted_at');
        }

        if ($queryTrackingNo) {
            $errorsQuery->where('return_plan_entry_errors.tracking', $queryTrackingNo);
            // 根据跟踪号查询，属于精确查询，不用限制时间了
            $removeTime = true;
        }

        if ($queryUserId) {
            $errorsQuery->where('return_plan_entry_errors.user_id', $queryUserId);
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();

            // 限制最大查询范围为3个月
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('return-plan-entry-errors.index.time-range-exceeded'));
            }
        }

        // 应用时间过滤：如果不是精准查询，则应用时间范围限制
        if (!$removeTime) {
            $errorsQuery->whereBetween('return_plan_entry_errors.created_at', [$fromDate, $toDate]);
        }

        $errors = $errorsQuery->select('return_plan_entry_errors.*')->orderBy('return_plan_entry_errors.created_at', 'desc')
            ->paginate(request('perPage', 20));

        $errors->transform(function ($value) use ($warehouseId) {
            $value->warehouse_id = $warehouseId;
            return $value;
        });

        return $this->response($errors);
    }

    /**
     * 大宗异常货物换标上架
     * @param ChangeBarcodePutAwayRequest $request
     * @throws LogicException
     * @throws \Illuminate\Validation\ValidationException
     */
    public function changeBarcodePutAway(ChangeBarcodePutAwayRequest $request)
    {
        $id = $request->input('id');
        $shelvesData = $request->input('shelves_data');
        /** @var ReturnPlanEntryError|null $entryError */
        $entryError = ReturnPlanEntryError::query()->find($id);
        if (!$entryError) {
            return $this->response([], Helper::trans('return-plan-entry-errors.change-barcode-put-away.not-found'), 404);
        }
        if ($entryError->state != ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE) {
            return $this->response([], Helper::trans('return-plan-entry-errors.change-barcode-put-away.invalid-state'), 422);
        }
        $sumCount = collect($shelvesData)->pluck('count')->sum();
        if ($entryError->count != $sumCount) {
            return $this->response([], Helper::trans('return-plan-entry-errors.change-barcode-put-away.count-mismatch'), 422);
        }
        // 旧条码必须不存在于产品列表
        $commodity = Commodity::query()
            ->where('barCode', $entryError->barcode)
            ->where('user_id', $entryError->user_id)
            ->first();
        if (!is_null($commodity)) {
            return $this->response([], Helper::trans('return-plan-entry-errors.change-barcode-put-away.normal-product', ['barcode' => $entryError->barcode]), 422);
        }

        // 新条码必须存在于产品列表
        $newCommodity = Commodity::query()
            ->where('barCode', $entryError->new_barcode)
            ->where('user_id', $entryError->user_id)
            ->first();
        if (is_null($newCommodity)) {
            return $this->response([], Helper::trans('return-plan-entry-errors.change-barcode-put-away.product-not-exist', ['barcode' => $entryError->new_barcode]), 422);
        }
        if ($entryError->entry) {
            $returnPlan = $entryError->entry;
        } else {
            $returnPlan = $entryError->entryBox->entry;
        }

        /**
         * 大宗货物独有逻辑，大宗货物不能上架流通区
         */
//        StorageManager::tempBulkEntriesPutAwayNotRack($shelvesData);

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);

        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $returnPlan->warehouse_id);
        /** @var string $now */
        $now = Carbon::now();
        DB::transaction(function () use ($shelvesData, $storageNumberList, $storageManager, $now, $newCommodity, $entryError, $returnPlan) {
            $userId = $entryError->user_id;
            $warehouseId = $returnPlan->warehouse_id;

            // 更新一下商品id
            foreach ($shelvesData as &$data) {
                $data['commodity_id'] = $newCommodity->id;
                $data['SKU'] = $newCommodity->SKU;
            }
            // 储位排他锁
            $storageManager->exclusiveBatchStorageLock(
                StorageManager::CHANGE_METHOD_RETURN_PLAN_ERROR,
                $returnPlan->id,
                ReturnPlanEntry::class,
                \auth()->id(),
                $warehouseId,
                $shelvesData
            );

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new PutawayWarehouseStorageBatch();
            $storageBatch->user_id = $userId;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = WarehouseStorage::CHANGE_METHOD_RETURN_PLAN_ERROR;
            $storageBatch->source_id = $entryError->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            try {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehouseStorage::tryHoldJudge($shelvesData, $warehouseId);
                foreach ($shelvesData as $shelves) {
                    $storageArea = $shelves['storage_area'];
                    $maxcount = $shelves['maxcount'];
                    $containerId = $shelves['container_id'];

                    // 库存变更
                    $manager = $newCommodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR);
                    $manager->setExternalData(array_merge($shelves, [
                        'source_id' => $entryError->id,
                        'container_type' => $shelves['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                        'storageBatch' => $storageBatch,
                        'warehouse_id' => $warehouseId,
                        'now' => $now,
                        'count ' => $shelves['count']
                    ]));
                    $manager->setStorageArea($storageArea); // 设置区域
                    $manager->setMaxcount($maxcount);  // 最大发货数量
                    $manager->setContainerId($containerId);  // 储位编号
                    $manager->doInventory();
                }

                // 计费以及扣费
                $entryError->doCharge([ChargeManager::getChargeName('CHARGE_NAME_CHANGE_BARCODE')]);

                $entryError->state = ReturnPlanEntryError::STATE_BARCODE_CHANGED;
                $entryError->save();
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::CHANGE_METHOD_RETURN_PLAN_ERROR);
            } catch (\Throwable $e) {
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::CHANGE_METHOD_RETURN_PLAN_ERROR);
                // 记录下系统级异常错误信息
                if ($e instanceof \Exception) {
                    // @codingStandardsIgnoreLine
                    Helper::writeLog('warehouse_3_0_error_info', json_encode(['大宗退仓异常货物换标入库上架异常', $e->getMessage(), $e->getTraceAsString()]));
                }
                throw $e;
            }
        });
    }

    /**
     * 认领条码并直接上架
     * @param ChangeBarcodePutAwayRequest $request
     */
    public function claimBarcodePutAway(ChangeBarcodePutAwayRequest $request)
    {
        $id = $request->input('id');
        $shelvesData = $request->input('shelves_data');
        /** @var ReturnPlanEntryError|null $entryError */
        $entryError = ReturnPlanEntryError::query()->find($id);
        if (!$entryError) {
            return $this->response([], Helper::trans('return-plan-entry-errors.claim-barcode-put-away.not-found'), 404);
        }
        $sumCount = collect($shelvesData)->pluck('count')->sum();
        if ($entryError->count != $sumCount) {
            return $this->response([], Helper::trans('return-plan-entry-errors.claim-barcode-put-away.count-mismatch'), 422);
        }
        // 旧条码必须存在于产品列表
        $commodity = Commodity::query()
            ->where('barCode', $entryError->barcode)
            ->where('user_id', $entryError->user_id)
            ->first();
        if (is_null($commodity)) {
            return $this->response([], Helper::trans('return-plan-entry-errors.claim-barcode-put-away.product-not-exist', ['barcode' => $entryError->barcode]), 422);
        }
        if ($entryError->entry) {
            $returnPlan = $entryError->entry;
        } else {
            $returnPlan = $entryError->entryBox->entry;
        }

        /**
         * 大宗货物独有逻辑，大宗货物不能上架流通区
         */
//        StorageManager::tempBulkEntriesPutAwayNotRack($shelvesData);

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);

        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $returnPlan->warehouse_id);
        /** @var string $now */
        $now = Carbon::now();
        $entryError->claim_state = ReturnPlanEntryError::CLAIM_STATE_START_CLAIM;
        $entryError->save();
        $entryError->refresh();
        DB::transaction(function () use ($shelvesData, $storageNumberList, $storageManager, $now, $commodity, $entryError, $returnPlan) {

            $userId = $entryError->user_id;
            $warehouseId = $returnPlan->warehouse_id;

            // 更新一下商品id
            foreach ($shelvesData as &$data) {
                $data['commodity_id'] = $commodity->id;
                $data['SKU'] = $commodity->SKU;
            }
            // 储位排他锁
            $storageManager->exclusiveBatchStorageLock(
                StorageManager::CHANGE_METHOD_RETURN_PLAN_ERROR,
                $returnPlan->id,
                ReturnPlanEntry::class,
                \auth()->id(),
                $warehouseId,
                $shelvesData
            );

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new PutawayWarehouseStorageBatch();
            $storageBatch->user_id = $userId;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = WarehouseStorage::CHANGE_METHOD_RETURN_PLAN_ERROR;
            $storageBatch->source_id = $entryError->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            try {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehouseStorage::tryHoldJudge($shelvesData, $warehouseId);
                foreach ($shelvesData as $shelves) {
                    $storageArea = $shelves['storage_area'];
                    $maxcount = $shelves['maxcount'];
                    $containerId = $shelves['container_id'];

                    // 库存变更
                    /** @psalm-suppress UndefinedPropertyAssignment */
                    $commodity->transferCount = $shelves['count'];
                    $inventoryManager = new ReturnErrorMatchedManager($commodity);
                    $inventoryManager->setExternalData(array_merge($shelves, [
                        'source_id' => $entryError->id,
                        'container_type' => $shelves['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                        'storageBatch' => $storageBatch,
                        'warehouse_id' => $warehouseId,
                        'now' => $now,
                    ]));
                    $inventoryManager->setStorageArea($storageArea); // 设置区域
                    $inventoryManager->setMaxcount($maxcount);  // 最大发货数量
                    $inventoryManager->setContainerId($containerId);  // 储位编号
                    $inventoryManager->doInventory();
                }

                $entryError->state = ReturnPlanEntryError::STATE_BARCODE_CLAIMED;
                $entryError->claim_state = ReturnPlanEntryError::CLAIM_STATE_END_CLAIM;
                $entryError->save();
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::CHANGE_METHOD_RETURN_PLAN_ERROR);
            } catch (\Throwable $e) {
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::CHANGE_METHOD_RETURN_PLAN_ERROR);
                // 记录下系统级异常错误信息
                if ($e instanceof \Exception) {
                    // @codingStandardsIgnoreLine
                    Helper::writeLog('warehouse_3_0_error_info', json_encode(['大宗退仓异常货物认领入库上架异常', $e->getMessage(), $e->getTraceAsString()]));
                }
                throw $e;
            }
        });
    }

    public function edit($id, ShowRequest $request)
    {
        $error = ReturnPlanEntryError::query()->find($id);

        return $this->response($error);
    }

    public function show($id, ShowRequest $request)
    {
        $error = ReturnPlanEntryError::query()->find($id);

        return $this->response($error);
    }

    public function update($id, UpdateRequest $request)
    {
        $error = ReturnPlanEntryError::query()->find($id);
        $images = [];

        foreach ($request->photos as $photo) {
            // 前端传过来的是oss相对路径，已经确认但是也先加上
            $photo = Helper::ossPath($photo);
            $images[] = $photo;
        }

        $error->photoTaken($images);

        return $this->response($error);
    }

    public function destroy($id, ShowRequest $request)
    {
        $error = ReturnPlanEntryError::query()->find($id);
        if (!$error) {
            return $this->response([], Helper::trans('return-plan-entry-errors.destroy.not-found'), 400);
        }

        $error->delete();
        return $this->response([], Helper::trans('return-plan-entry-errors.destroy.success'));
    }
}
