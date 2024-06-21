<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/20
 * Time: 上午2:46.
 */

namespace App\Http\Controllers\Admin;

use App\BulkStorageBox;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\OrderItem\PutAwayShelvesRequest;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\BulkWarehouseBox;
use App\BulkCommodity;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\WeChatService;
use App\Traits\ImagesToPdf;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehousesStorage;
use App\WxUser;
use App\InventoryLog;
use App\Services\ExcelWriter\ReturnPlanEntryWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use stdClass;

class ReturnPlanEntriesController extends BaseController
{
    use ImagesToPdf;

    public function list(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('state');
        $queryDateRange = $request->input('queryDateRange');
        $multiOrderIdOrTrackingNo = $request->input('multiOrderIdOrTrackingNo');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $ordersQuery = ReturnPlanEntry::query()
            ->orderBy('created_at', 'desc');

        if (!$exportExcel || ($exportExcel && !$ids)) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($multiOrderIdOrTrackingNo) {
            $multiOrderIdOrTrackingNo = \explode(',', $multiOrderIdOrTrackingNo);
            $ordersQuery->where(function (Builder $query) use ($multiOrderIdOrTrackingNo) {
                $query->whereHas('boxes', function (Builder $_query) use ($multiOrderIdOrTrackingNo) {
                    return $_query->whereIn('trackingNumber', $multiOrderIdOrTrackingNo);
                })
                    ->orWhereIn('entryId', $multiOrderIdOrTrackingNo);
            });
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        if ($queryState) {
            if ($queryState == ReturnPlanEntry::SHOW_STATE_DELETED) {
                $ordersQuery->withTrashed()->whereNotNull('deleted_at');
            } else {
                $ordersQuery->where('state', $queryState);
            }
        }

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($exportExcel) {
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }

            return (new ReturnPlanEntryWriter($ordersQuery->with('warehouse')->get(), '退仓入库清单.csv'))->download();
        }

        $orders = $ordersQuery->paginate(request('perPage', 20));

        return $this->response($orders);
    }

    public function search(Request $request)
    {
        // 扫描进来的原始Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');

        $box = ReturnPlanEntryBox::with([
            'entry',
            'items.commodity'
        ])
            ->whereHas('entry')
            ->where(function ($query) use ($query1, $query2) {
                $query->where('trackingNumber', $query1)
                    ->orWhere('trackingNumber', $query2);
            })
            ->first();

        if (!$box) {
            return $this->response();
        }

        // box所属退仓入库单是否属于当前仓库
        $warehouseId = BulkCommodity::currentWarehouse();
        if ($warehouseId != $box->entry->warehouse_id) {
            return $this->response([], '退仓计划属于仓库: ' . $box->entry->warehouse_id . ', 当前仓库为：' . $warehouseId, 422);
        }
        // 这里不能抛出异常，需要前端根据状态来决定 是可以清点 还是上架
//        if (!$box->canCheck()) {
//            return $this->response([], 'Tracking状态不正确: ' . $box->state, 422);
//        }

        if (!$box->entry->canCheck()) {
            return $this->response([], '退仓计划状态不正确: ' . $box->entry->state, 422);
        }

        return $this->response($box);
    }

    public function putAwayShelves(PutAwayShelvesRequest $request)
    {
        $shelvesData = $request->input('shelves_data');
        $stockTakeId = $request->input('stocktake_id');
        $isInboundFirst = $request->input('isInboundFirst', false);

        // 验证上架数据和清点数据是否一致
        StorageManager::validateStockTakeAndPutAwayDataAgree($stockTakeId, $shelvesData);

        $res = null;
        /** @var string $now */
        $now = Carbon::now();
        // 拿取清点条目
        /** @var WarehouseEntriesStocktake|null $stockTake */
        $stockTake = WarehouseEntriesStocktake::findOrFail($stockTakeId);
        /** @var ReturnPlanEntryBox|null $returnBox */
        $returnBox = $stockTake->items->first()->returnBox;

        // 拿取退仓计划
        /** @var ReturnPlanEntry|null $entry */
        $entry = $returnBox->entry;
        $warehouseId = $entry->warehouse_id;

        /**
         * 大宗货物独有逻辑，大宗货物不能上架流通区
         */
        StorageManager::tempBulkEntriesPutAwayNotRack($shelvesData);

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('storage_area', 'container_id')->toArray();
        $storageManager = new StorageManager();

        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        DB::transaction(function () use ($shelvesData, $storageNumberList, $storageManager, $stockTakeId, &$res, $now, $warehouseId, $entry, $returnBox, $isInboundFirst) {
            $userId = $entry->user_id;

            // 储位排他锁
            $storageManager->exclusiveBatchStorageLock(
                StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES,
                $entry->id,
                ReturnPlanEntry::class,
                \auth()->id(),
                $warehouseId,
                $shelvesData
            );

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new BulkWarehousesPutStorageBatch();
            $storageBatch->user_id = $userId;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY;
            $storageBatch->source_id = $entry->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            try {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehousesStorage::tryHoldJudge($shelvesData, $warehouseId);
                foreach ($shelvesData as $shelves) {
                    $count = $shelves['count'];
                    $commodityId = $shelves['commodity_id'];
                    $storageArea = $shelves['storage_area'];
                    $maxcount = $shelves['maxcount'];
                    $containerId = $shelves['container_id'];

                    /** @var BulkCommodity|null $commodity */
                    $commodity = BulkCommodity::query()
                        ->find($commodityId);
                    if (empty($commodity)) {
                        throw new LogicException($commodityId . '，商品不存在');
                    }
                    // 库存变更
                    /** @psalm-suppress UndefinedPropertyAssignment */
                    $commodity->transferCount = $count;
                    $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
                    $manager->setExternalData(
                        array_merge(
                            $shelves,
                            [
                                'container_type' => $shelves['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                                'warehouse_id' => $warehouseId,
                                'stocktake_id' => $stockTakeId,
                                'storageBatch' => $storageBatch,
                                'stocktake_item_id' => $shelves['stocktake_item_id'] ?? null,
                                'now' => $now,
                            ]
                        )
                    );
                    $manager->setStorageArea($storageArea); // 设置区域
                    $manager->setMaxcount($maxcount);  // 最大发货数量
                    $manager->setContainerId($containerId);  // 储位编号
                    $manager->doInventory();
                    $res[$shelves['container_id']] = $manager->result;
                }

                // 执行扣费
                // 保存退仓的一些扣费属性
                $returnBox->is_inbound_first = $isInboundFirst;
                $returnBox->save();
                // 这里要设置一个储位编号，没有储位编号所以不设置，只执行后面的检查逻辑
                $returnBox->performCheck();
                $returnBox->charge();

                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES);
            } catch (\Throwable $e) {
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES);
                // 记录下系统级异常错误信息
                if ($e instanceof \Exception) {
                    Helper::writeLog('warehouse_3_0_error_info', json_encode(['大宗退仓入库上架异常', $e->getMessage(), $e->getTraceAsString()]));
                }
                throw new \Exception($e);
            }
        });

        return $this->response($res);
    }

    /**
     * @description 已启用，随后删除。
     * 退仓计划根据清点来上架
     */
    public function doPutAway(Request $request)
    {
        $id = $request->json('id'); // 清点的 id
        /** @var WarehouseEntriesStocktake $stockTake */
        $stockTake = WarehouseEntriesStocktake::findOrFail($id);

        if ($stockTake->status != WarehouseEntriesStocktake::STATUS_WAIT_PUT) {
            throw new LogicException('该清点记录不是等待上架状态');
        }

        $barcodes = $stockTake->items->map(function ($item) {
            /** @var BulkCommodity $bulkCommodity */
            $bulkCommodity = BulkCommodity::find($item->commodity_id);
            return [
                'barcode' => $bulkCommodity->barCode,
                'count' => $item->count,
            ];
        });

        $isTruck = $request->json('isTruck');
        $isInboundFirst = $request->json('isInboundFirst', false);

        $warehouseId = BulkCommodity::currentWarehouse();

        $returnBox = $stockTake->items->first()->returnBox;


        $entry = $returnBox->entry;

        $warehouseBox = BulkWarehouseBox::build(
            $barcodes,
            $warehouseId,
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            $returnBox->trackingNumber,
            [],
            $isTruck,
        );

        DB::transaction(function () use ($stockTake, $entry, &$container, $returnBox, $warehouseBox, $isInboundFirst) {
            //创建上架批次记录
            $storageBatch = $this->createStorageBatch($warehouseBox, $entry);
            $warehouseBox->setMeta('storageBatch', $storageBatch);

            $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
            $manager->setMeta([
                'entry_no' => $entry->entryId,
                'entry_id' => $entry->id,
            ]);
            $manager->doInventory();
            $container = $manager->result;

            $returnBox->is_inbound_first = $isInboundFirst;

            $returnBox->save();
            $returnBox->performCheck($container->id);
            $returnBox->charge();

            $stockTake->runEvent("finished");
        });

        return $this->response($container);
    }

    /**
     * 退仓计划入库.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function warehousePlan(Request $request)
    {

        return $this->doPutAway($request);

//        $tracking = $request->json('tracking');
//        $unExistBarcodes = $request->json('unExistBarcodes', []);
//        $barcodes = $request->json('barcodes', []);
//        $isTruck = $request->json('isTruck');
//        $isInboundFirst = $request->json('isInboundFirst');
//
//        $container = new stdClass();
//
//        $warehouseId = BulkCommodity::currentWarehouse();
//
//        $warehouseBox = BulkWarehouseBox::build(
//            $barcodes,
//            $warehouseId,
//            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
//            $tracking,
//            $unExistBarcodes,
//            $isTruck
//        );
//
//        // 检查是否存在用户自建的退仓计划
//        $entryBox = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
//
//        if ($entryBox) {
//            DB::transaction(function () use (&$container, $entryBox, $warehouseBox, $isInboundFirst) {
//                //创建上架批次记录
//                $storageBatch = $this->createStorageBatch($warehouseBox, $entryBox->entry);
//                $warehouseBox->setMeta('storageBatch', $storageBatch);
//
//                $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
//                $manager->setMeta([
//                    'entry_no' => $entryBox->entry->entryId,
//                    'entry_id' => $entryBox->entry->id,
//                ]);
//                $manager->doInventory();
//                $container = $manager->result;
//
//                $entryBox->is_inbound_first = $isInboundFirst;
//                $entryBox->save();
//                $entryBox->performCheck($container->id);
//                $entryBox->charge();
//            });
//        } else {
//            DB::transaction(function () use (&$container, $isTruck, $isInboundFirst, $tracking, $barcodes, $warehouseBox) {
//                //先创建上架批次记录，后面再给source Id 赋值。
//                $storageBatch = $this->createStorageBatch($warehouseBox, null);
//                $warehouseBox->setMeta('storageBatch', $storageBatch);
//
//                $entryAttributes = [
//                    'is_truck' => (bool)$isTruck,
//                    'is_inbound_first' => (bool)$isInboundFirst,
//                    'user_id' => $warehouseBox->userId(),
//                    'boxes_count' => 1,
//                ];
//                $entry = new ReturnPlanEntry($entryAttributes);
//                $entry->save();
//
//                $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
//                $manager->setMeta([
//                    'entry_no' => $entry->entryId,
//                    'entry_id' => $entry->id,
//                ]);
//                $manager->doInventory();
//                $container = $manager->result;
//
//                $boxAttributes = [
//                    'boxId' => 1,
//                    'trackingNumber' => $tracking,
//                    'container_id' => $container->id,
//                ];
//                $entry = ReturnPlanEntry::build($entry, $boxAttributes, $barcodes);
//
//                //给上架批次保存source id
//                $storageBatch->source_id = $entry->id;
//                $storageBatch->save();
//
//                $box = $entry->boxes()->first();
//                $box->is_inbound_first = $isInboundFirst;
//                $box->save();
//                $box->charge();
//            });
//        }
//
//        ReturnPlanEntryError::build($unExistBarcodes, $warehouseBox->userId(), $tracking, $warehouseId);
//
//        $box = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
//        $newContainer = Redis::get('new_container_' . $box->entry->user_id);
//
//        $container->tracking = $tracking;
//
//        return $this->response($container);
    }

    protected function createStorageBatch(BulkWarehouseBox $warehouseBox, $entry = null)
    {
        //创建上架批次记录
        $storageBatch = new BulkWarehousesPutStorageBatch();
        $storageBatch->user_id = $warehouseBox->userId();
        $storageBatch->warehouse_id = $warehouseBox->warehouseId();
        //$storageBatch->type = $warehouseBox->storageType();
        $storageBatch->source = $warehouseBox->sourceFrom();
        $storageBatch->source_id = $entry ? $entry->id : null;
        $storageBatch->put_at = Carbon::now();
        $storageBatch->save();
        return $storageBatch;
    }

    public function showBox($boxId)
    {
        $box = ReturnPlanEntryBox::query()
            ->with('items.commodity')
            ->find($boxId);

        if (empty($box)) {
            throw new LogicException('box 详情未找到');
        }

        return $this->response($box);
    }

    public function destroy($id)
    {
        $entry = ReturnPlanEntry::query()->find($id);

        if ($entry->state != ReturnPlanEntry::STATE_CHECKED) {
            foreach ($entry->boxes as $box) {
                foreach ($box->items as $item) {
                    $item->delete();
                }
                $box->delete();
            }
            $entry->delete();

            return $this->response([], '删除成功');
        } else {
            return $this->response([], '已完成清点, 无法删除', 400);
        }
    }

    public function printLabel($id, $type)
    {
        $imageUrls = [];
        if ($type == 1) {
            $order = ReturnPlanEntry::find($id);
            $boxes = $order->boxes;
            foreach ($boxes as $box) {
                $imageUrls = array_merge($imageUrls, $order->getSortImage($box));
            }
        } else {
            $box = BulkStorageBox::where('tracking_no', $id)->first();
            $imageUrls = $box->entryBox->entry->getSortImage($box, true);
        }

        $file = $this->imagesToPdf($imageUrls);

        return redirect('/labels-dir/' . basename($file));
    }
}
