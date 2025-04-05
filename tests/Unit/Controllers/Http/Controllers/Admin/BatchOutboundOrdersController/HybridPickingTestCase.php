<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Commodity;
use App\Models\HybridPickingOrderJobEventLog;
use App\Models\RobotToteBin;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\InvalidCastException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\ExpectationFailedException;
use SebastianBergmann\RecursionContext\InvalidArgumentException as RecursionContextInvalidArgumentException;
use Tests\FeatureTestCase;

class HybridPickingTestCase extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 模拟出库单
     * @param mixed $batchId
     * @param mixed $warehouseId
     * @param mixed $storageArea
     * @return \App\OutboundOrder
     * @throws BindingResolutionException
     * @throws Exception
     */
    public function factoryOrder($batchId, $warehouseId, $storageArea)
    {
        $user = \factory(User::class)->create();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $user->id,
            'warehouse_id' => $warehouseId,
        ]);
        $order->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order->stock_sufficiency = true;
        $order->save();

        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
        ]);

        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => \random_int(1, 100),
        ]);
        $orderItem->lock_status = OrderItem::SKU_SUFFINCIENCY;
        $orderItem->save();

        if (Warehouse::AREA_RACK == $storageArea) {
            $this->factoryWarehouseStorage($commodity, $order, $storageArea);
        } elseif (Warehouse::AREA_STACK == $storageArea) {
            $this->factoryWarehouseStorage($commodity, $order, $storageArea);
        } else {
            $this->factoryWarehouseStorage($commodity, $order, Warehouse::AREA_RACK);

            for ($i = 0; $i < 4; $i++) {
                $commodity = factory(Commodity::class)->create([
                    'user_id' => $user->id,
                ]);

                $orderItem = factory(OrderItem::class)->create([
                    'orderable_id' => $order->id,
                    'orderable_type' => OutboundOrder::class,
                    'commodity_id' => $commodity->id,
                    'count' => \random_int(1, 100),
                ]);
                $orderItem->lock_status = OrderItem::SKU_SUFFINCIENCY;
                $orderItem->save();

                // 流通区
                if ($i % 2 == 0) {
                    $this->factoryWarehouseStorage($commodity, $order, Warehouse::AREA_RACK);
                // 密集区
                } else {
                    $this->factoryWarehouseStorage($commodity, $order, Warehouse::AREA_STACK);
                }
            }
        }

        return $order;
    }

    /**
     * 模拟库存
     * @param mixed $commodity
     * @param mixed $order
     * @param mixed $storageArea
     * @param mixed $container 是否指定储位
     * @return void
     * @throws BindingResolutionException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function factoryWarehouseStorage($commodity, $order, $storageArea, $container = null)
    {
        // 构造仓储货物
        if (null === $container) {
            $container = factory(WarehouseStorage::class)->create([
                'commodity_id' => $commodity->id,
                'storage_area' => $storageArea,
                'warehouse_id' => $order->warehouse->id,
            ]);
        }

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);

        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => $storageArea,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => $storageArea,
        ]);

        $backlog = new WarehouseStorageCommodityBacklog([
            'source_id' => $order->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse_id,
            'count' => 1,
            'container_id' => $container->container_id,
            'batch_id' => 1,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $backlog->save();
    }

    /**
     * 创建从指定区域拣货的拣货批次
     * @param string $sortArea
     * @return \Illuminate\Testing\TestResponse $response
     * @throws BindingResolutionException
     * @throws InvalidArgumentException
     * @throws ExpectationFailedException
     * @throws GlobalInvalidArgumentException
     */
    public function storeBatchOutboundOrderSpecifySortArea($sortArea = 'rack', $sortWith = OutboundOrderPickingBatch::SORT_WITH_HYBRID)
    {
        $orderIds = [];
        for ($i = 0; $i < 10; $i++) {
            $order = $this->factoryOrder(null, 1, $sortArea);

            $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
                ->where([
                    'source_id'     => $order->id,
                ])
                ->orderByDesc('created_at')
                ->get();

            /** @var WarehouseStorageCommodityBacklog $backLog */
            foreach ($backLogs as $backLog) {
                $backLog->storage_area = $sortArea;
                $backLog->save();
                $backLog->container->container_id = $backLog->container_id;
                $backLog->container->save();
            }

            $orderIds[] = $order->id;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.store'),
            [
                'ids' => $orderIds,
                'sortWith' => $sortWith,
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]
        );

        return $response;
    }

    /**
     * 混合拣货
     * @param bool $isHold
     * @param string $sortArea
     * @param bool $hasDeletedOrder
     * @return OutboundOrderPickingBatch
     * @throws BindingResolutionException
     * @throws Exception
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     * @throws RecursionContextInvalidArgumentException
     * @throws ExpectationFailedException
     * @throws ModelNotFoundException
     */
    public function sortWithHybrid(bool $isHold = false, string $sortArea = 'rack', bool $hasDeletedOrder = false)
    {
        $warehouseId = 1;
        $response = $this->storeBatchOutboundOrderSpecifySortArea(OutboundOrderPickingBatch::SORT_AREA_RACK, OutboundOrderPickingBatch::SORT_WITH_HYBRID);
        $response->assertOk();

        $batchOutboundOrder = OutboundOrderPickingBatch::query()
        ->where('sort_area', OutboundOrderPickingBatch::SORT_AREA_RACK)
        ->where('sort_with', OutboundOrderPickingBatch::SORT_WITH_HYBRID)
        ->where('hybrid_job_created', true)
        ->first();

        switch ($sortArea) {
            case OutboundOrderPickingBatch::SORT_AREA_MIX:
                $batchOutboundOrder->sort_area = OutboundOrderPickingBatch::SORT_AREA_MIX;
                for ($i = 0; $i < 10; $i++) {
                    // 流通区
                    if ($i % 2 == 0) {
                        $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_RACK);
                    // 密集区
                    } else {
                        $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_STACK);
                    }
                }
                break;
            case OutboundOrderPickingBatch::SORT_AREA_RACK:
                $batchOutboundOrder->sort_area = OutboundOrderPickingBatch::SORT_AREA_RACK;
                for ($i = 0; $i < 10; $i++) {
                    $outboundOrder = $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_RACK);
                    // mock 一个已删除的订单
                    if ($hasDeletedOrder && 0 == $i) {
                        $outboundOrder->delete();
                    }
                }
                break;
            case OutboundOrderPickingBatch::SORT_AREA_STACK:
                $batchOutboundOrder->sort_area = OutboundOrderPickingBatch::SORT_AREA_STACK;
                for ($i = 0; $i < 10; $i++) {
                    $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_STACK);
                }
                break;
            default:
                break;
        }
        $batchOutboundOrder->save();

        return $batchOutboundOrder;
    }

    function toteInDuctSuccess(OutboundOrderPickingBatch $batchOutboundOrder)
    {
        // mock 放置料箱
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $toteBin = factory(RobotToteBin::class)->create();
            $requestData = [
                'EventType' => 'TOTEINDUCT',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'ToteId' => $toteBin->label_sn,
                'RequestId' => $orderJob->createRequestId(),
            ];
            $eventLogId = $orderJob->createEventLog($requestData, 'WAREHOUSE');
            $evetLog = HybridPickingOrderJobEventLog::query()->find($eventLogId);
            $orderJob->jobCallback($requestData, $evetLog);
        }
    }
}
