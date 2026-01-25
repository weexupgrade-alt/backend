<?php

namespace Services\Business\InboundOrder\PutAway\Logic;

use App\AdminUser;
use App\Commodity;
use App\InboundOrderStocktake;
use App\InventoryLog;
use App\OrderAddress;
use App\OrderItem;
use App\PutawayWarehouseStorageBatch;
use App\ReturnOrder;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Services\Business\InboundOrder\StockTake\StockTakeService;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Tests\TestCase;

class ReturnOrderPutAwayServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        // 模拟登陆， 拿取管理员id
        $adminUser = AdminUser::find(1);
        $token = auth()->login($adminUser);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);

        $commodity1 = factory(Commodity::class)->create();
        /** @var ReturnOrder $returnOrder */
        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'orderId' => '123456789',
            'shipping_channel_key' => 'UPS_GRD',
            'created_at' => Carbon::now()->subDays(),
            'user_id' => $commodity1->user_id,
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity1->id,
            'count' => 10,
        ]);
        $orderAddress = factory(OrderAddress::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
        ]);
        $returnOrder->items()->save($orderItem);
        // 确认订单
        $returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder->save();
        //        $returnOrder->runEvent('confirm');

        // 走清点流程
        $requestData = [
            'source_id' => $orderItem->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER,
            'container_standard' => '规格数据', // @codingStandardsIgnoreLine
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 10,
                    'unqualified_count' => 2,
                ]
            ],
        ];
        // 填写正常的长宽高属性
        $requestData['commodities'] = [
            [
                'id' => $commodity1->id,
                'count' => 10,
                'unqualified_count' => 2,
                'length' => 1,
                'width' => 2,
                'height' => 3,
                'weight' => 10,
            ]
        ];
        $service = StockTakeService::getService(InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER, $requestData);
        $service->handle();

        $returnOrder->refresh();
        $extendInfo = $returnOrder->extend_info;
        $this->assertEquals(3, $extendInfo['actualLength']);
        $this->assertEquals(2, $extendInfo['actualWidth']);
        $this->assertEquals(1, $extendInfo['actualHeight']);
        $this->assertEquals(10, $extendInfo['actualWeight']);

        $stockTakeId = InboundOrderStocktake::query()->orderBy('id', 'desc')->first()->id;
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        // 记录退件上架前的库存数量
        $beforeMountedCount = WarehouseStorageBoxCommodity::query()
            ->where('commodity_id', $commodity1->id)
            ->sum('mounted_count');

        $requestData = [
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 10,
                    'maxcount' => 10,
                ]
            ],
            'item_id' => $orderItem->id,
        ];
        $service = PutAwayService::getService('return_order_put_away', $requestData);
        $service->handle();

        // 记录上架后库存数量
        $afterMountedCount = WarehouseStorageBoxCommodity::query()
            ->where('commodity_id', $commodity1->id)
            ->sum('mounted_count');
        $this->assertEquals($afterMountedCount, $beforeMountedCount + 10);

        // 验证是否占用到储位了，
        $storage = WarehouseStorage::query()->where('id', $storage->id)->first();
        $this->assertEquals($commodity1->id, $storage->commodity_id);

        // 验证记录了上架时间
        $this->assertNotNull($returnOrder->refresh()->put_on_at);

        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $storage->commodity_id)
            ->first();

        // 查看箱子数据是否正常写入
        $storage->refresh();
        $box = WarehouseStorageBox::query()->where('container_id', $storage->id)->first();
        if (empty($box)) {
            throw new \Exception('创建箱子失败'); // @codingStandardsIgnoreLine
        }
        $this->assertEquals($box->tracking_no, 'commodity-' . $storage->commodity_id);
        $this->assertEquals($box->tracking_no, 'commodity-' . $warehouseStorageCommodity->commodity_id);
        $this->assertEquals($box->id, $warehouseStorageCommodity->box_id);

        // 查看批次数据是否写入
        $batch = PutawayWarehouseStorageBatch::query()->where([
            'source' => InventoryLog::CHANGE_METHOD_RETURN_ORDER,
            'source_id' => $returnOrder->id,
        ])->first();
        $this->assertNotNull($batch);
        $this->assertEquals($commodity1->user_id, $batch->user_id);
        $this->assertEquals($returnOrder->warehouse_id, $batch->warehouse_id);

        // 老批次的 批次id查看是否插入
        $this->assertEquals($warehouseStorageCommodity->storage_batch_id, $batch->id);

        // 查看批次详情是否写入
        $batchItem = $batch->getCommodityBatch($storage->commodity_id);
        $this->assertNotNull($batchItem);
        $this->assertNotNull($batchItem->currency);

        // 查看下储位历史是否正常创建
        $history = $storage->currentHistory();
        $this->assertNotNull($history);
        $this->assertEquals(WarehouseStorage::TYPE_BOX, $history->type);
        $this->assertEquals($commodity1->user_id, $history->user_id);
        $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_ORDER, $history->source);
        $this->assertEquals('USD', $history->currency);

        // 看下出入库日志
        $log = WarehouseInventoryLog::query()->orderBy('id', 'desc')->first();
        // 看下储位区域写进来了没有
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_DEFAULT, $log->container_type);
    }
}
