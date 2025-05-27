<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderItem\PutAwayShelvesRequest;
use App\Http\Requests\Admin\OrderItem\ShowRequest;
use App\Http\Requests\Admin\OrderItem\UpdateRequest;
use App\InventoryLog;
use App\OrderItem;
use App\OutboundOrder;
use App\PutawayWarehouseStorageBatch;
use App\ReturnOrder;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Http\Request;

class OrderItemsController extends Controller
{
    public function show($id, ShowRequest $request)
    {
        $item = OrderItem::with('commodity')->find($id);

        $data = [
            'item' => $item,
            'containerId' => null,
        ];

        return $this->response($data);
    }

    /**
     * 退件订单上架
     *
     * @param \Illuminate\Http\Request $request
     * @param                          $id
     * @return \Illuminate\Http\JsonResponse
     * @throws \App\Exceptions\LogicException
     */
    public function putAway(Request $request, $id)
    {
        Helper::deprecatedLog("OrderItemsController::putaway");
        $mountCount   = $request->json('mount_count');
        $actualWeight = $request->json('actual_weight');
        $actualLength = $request->json('actual_length');
        $actualWidth  = $request->json('actual_width');
        $actualHeight = $request->json('actual_height');

        //实际长宽高和重量必须填写 见issue #1002
        if (!$actualWeight || !$actualLength || !$actualWidth || !$actualHeight) {
            throw new LogicException(Helper::trans('order-items.put-away.actual-dimensions-required'));
        }

        $item = OrderItem::find($id);
        if (!$item) {
            throw new LogicException(Helper::trans('order-items.put-away.invalid-item-id'));
        }

        $order = $item->orderable;

        if (is_null($order)) {
            throw new LogicException(Helper::trans('order-items.put-away.order-not-found'));
        }

        if ($order->state == OutboundOrder::STATE_FINISHED) {
            throw new LogicException(Helper::trans('order-items.put-away.order-finished'));
        }

        // 退件ali单
        if ($item->orderable_type == ReturnOrder::class) {
            [$actualLength, $actualWidth, $actualHeight] = \App\Helper::fixAllDimensions($actualLength, $actualWidth, $actualHeight, 'put-away', $order);
            // 对实际长宽高进行校正
            if (!\App\Helper::isDimensionsCorrect($actualLength, $actualWidth, $actualHeight)) {
                [$actualLength,$actualWidth,$actualHeight] = \App\Helper::dimensionsCorrect($actualLength, $actualWidth, $actualHeight);
            }

            $order->actualWeight = $actualWeight;
            $order->actualLength = $actualLength;
            $order->actualWidth  = $actualWidth;
            $order->actualHeight = $actualHeight;

            // 保存当次获取到的长宽高重量
            $extendInfo = $order->extend_info;
            $extendInfo['actualWeight'] = $actualWeight;
            $extendInfo['actualLength'] = $actualLength;
            $extendInfo['actualWidth'] = $actualWidth;
            $extendInfo['actualHeight'] = $actualHeight;
            $order->extend_info = $extendInfo;
            $order->save();
        }

        $res = null;
        \DB::transaction(function () use ($item, $order, $mountCount, &$res) {
            //记录上架数量
            $item->meta = ['mount_count' => $mountCount];
            $item->save();

            // 库存变更
            $item->commodity->transferCount = $mountCount;
            $manager = $item->commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_ORDER);
            $manager->setExternalData([
                'warehouse_id' => $order->warehouse_id,
                'order' => $order,
            ]);
            $manager->doInventory();
            $res = $manager->result;

            // 普通退件订单进行重复无效的扣费，ali退件订单进行真实扣费
            if ($item->orderable_type == ReturnOrder::class) {
                $chargeType = ChargeManager::CHARGE_TERM_MUTIPLE;

                $chargeManager = $order->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id]);
                $chargeManager->doCharge($chargeType);
            }

            if ($order->allMounted()) {
                $order->runEvent('finish');
            }
        });

        return $this->response($res);
    }

    public function putAwayShelves($id, PutAwayShelvesRequest $request)
    {
        /** @var OrderItem $item */
        $item = OrderItem::query()->find($id);
        if ($item == null) {
            throw new LogicException(Helper::trans('order-items.put-away-shelves.invalid-item-id'));
        }
        $order = $item->orderable;
        if (is_null($order)) {
            throw new LogicException(Helper::trans('order-items.put-away-shelves.order-not-found'));
        }
        if ($order->state == OutboundOrder::STATE_FINISHED) {
            throw new LogicException(Helper::trans('order-items.put-away-shelves.order-finished'));
        }

        $shelvesData = $request->input('shelves_data');
        $stockTakeId = $request->input('stocktake_id');

        // 验证上架数据和清点数据是否一致
        StorageManager::validateStockTakeAndPutAwayDataAgree($stockTakeId, $shelvesData);

        $res = null;
        /** @var string $now */
        $now = Carbon::now();
        $storageManager = new StorageManager();
        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $order->warehouse_id);

        \DB::transaction(function () use ($item, $order, $shelvesData, $storageNumberList, $storageManager, $stockTakeId, &$res, $now) {
            // 储位排他锁
            $storageManager->exclusiveBatchStorageLock(
                StorageManager::SOURCE_TYPE_RETURN_PLAN,
                $order->id,
                OutboundOrder::class,
                \auth()->id(),
                $order->warehouse_id,
                $shelvesData
            );

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new PutawayWarehouseStorageBatch();
            $storageBatch->user_id = $order->user_id;
            $storageBatch->warehouse_id = $order->warehouse_id;
            $storageBatch->source = InventoryLog::CHANGE_METHOD_RETURN_ORDER;
            $storageBatch->source_id = $order->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            try {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehouseStorage::tryHoldJudge($shelvesData, $order->warehouse_id);
                $mountCount = 0; // 上架数量
                foreach ($shelvesData as $shelves) {
                    $count = $shelves['count'];
                    $mountCount += $count;
                    $commodityId = $shelves['commodity_id'];
                    $storageArea = $shelves['storage_area'];
                    $maxcount = $shelves['maxcount'];
                    $containerId = $shelves['container_id'];

                    /** @var Commodity|null $commodity */
                    $commodity = Commodity::query()
                        ->find($commodityId);
                    if (empty($commodity)) {
                        throw new LogicException(Helper::trans('order-items.put-away-shelves.commodity-not-exist', ['commodityId' => $commodityId]));
                    }
                    // 库存变更
                    /** @psalm-suppress UndefinedPropertyAssignment    */
                    $commodity->transferCount = $count;
                    $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_ORDER);
                    $manager->setExternalData([
                        'container_type' => $shelves['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                        'warehouse_id' => $order->warehouse_id,
                        'order' => $order,
                        'stocktake_id' => $stockTakeId,
                        'storageBatch' => $storageBatch,
                        'now' => $now,
                    ]);
                    $manager->setStorageArea($storageArea); // 设置区域
                    $manager->setMaxcount($maxcount);  // 最大发货数量
                    $manager->setContainerId($containerId);  // 储位编号
                    $manager->doInventory();
                    $res = $manager->result;
                }
                //记录上架数量
                $item->meta = ['mount_count' => $mountCount];
                $item->save();
                $storageManager->batchStorageDeleteLock($storageNumberList, $order->warehouse_id, StorageManager::SOURCE_TYPE_RETURN_PLAN);
            } catch (\Throwable $e) {
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $order->warehouse_id, StorageManager::SOURCE_TYPE_RETURN_PLAN);
                // 记录下系统级异常错误信息
                if ($e instanceof \Exception) {
                    Helper::writeLog('warehouse_3_0_error_info', json_encode(['退件上架异常', $e->getMessage(), $e->getTraceAsString()]));
                }
                throw $e;
            }

            // 普通退件订单进行重复无效的扣费，ali退件订单进行真实扣费
            if ($item->orderable_type == ReturnOrder::class) {
                $chargeType = ChargeManager::CHARGE_TERM_MUTIPLE;
                if ($order->source == ReturnOrder::SOURCE_ALI) {
                    $chargeType = '';
                    $order->savePriceTable();
                }

                $chargeManager = $order->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id]);
                $chargeManager->doCharge($chargeType);
            }

            if ($order->allMounted()) {
                $order->runEvent('finish');
            }
        });

        return $this->response($res);
    }


    public function update($id, UpdateRequest $request)
    {
        $meta = $request->json('meta');
        /** @var OrderItem $item */
        $item = OrderItem::query()->find($id);

        $newMeta = array_merge($item->meta, $meta);
        $item->meta = $newMeta;
        $item->save();

        return $this->response();
    }
}
