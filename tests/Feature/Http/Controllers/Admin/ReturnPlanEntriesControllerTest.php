<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkWarehouseBox;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ReturnPlanEntriesController.php
 */
class ReturnPlanEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testShowBox()
    {
        $returnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create();
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $returnPlanEntryBox->id,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/box/485197200037646336
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/box/' . $returnPlanEntryBox->id, $body);
            $response->assertStatus(200);
        }

        $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/box/' . 12343);
        $response->assertStatus(422);
    }

    /**
     * @return void
     */
    public function testSearch()
    {
        $bodyList = array(
            0 =>
                array(
                    'query1' => '2440060286',
                    'query2' => '2440060286',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/search
             * method = GET
             * body = [{"query1":"2440060286","query2":"2440060286"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/search', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testList()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680438516185',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680590803514',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => '82285',
                ),
            2 =>
                array(
                    'g' => '1680602601019',
                    'perPage' => '50',
                    'page' => '1',
                    'multiOrderIdOrTrackingNo' => null,
                    'queryUserId' => '82644',
                ),
            3 =>
                array(
                    'g' => '1681373256608',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => 81001,
                    'multiOrderIdOrTrackingNo' => '1Z04W6749032038798,1Z04W6749032038799',
                    'warehouseId' => '11',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/list
             * method = GET
             * body = [{"g":"1680438516185","perPage":"50","page":"1"},{"g":"1680590803514","perPage":"50","page":"1","queryUserId":"82285"},{"g":"1680602601019","perPage":"50","page":"1","queryTrackingNo":null,"queryUserId":"82644"},{"g":"1681373256608","perPage":"50","page":"1","queryUserId":null,"queryTrackingNo":"1Z04W6749032038798","warehouseId":"11"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/list', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testWarehousePlan()
    {
        $this->mockMessageServer();
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'barcode' => 'X0039LDC5X',
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create();
        $warehouseId = 1;
        $isTruck = true;
        $tracking = "2440060286";
        $barcodes = array(
            0 =>
                array(
                    'barcode' => $bulkCommodity->barcode,
                    'count' => 22,
                    'height' => '14.00',
                    'length' => '90.00',
                    'width' => '48.00',
                    'weight' => '10500.00',
                    'return_scan' => 1,
                ),
        );
        $unExistBarcodes = [];
        $warehouseBox = BulkWarehouseBox::build(
            $barcodes,
            $warehouseId,
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            $tracking,
            $unExistBarcodes,
            $isTruck
        );
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_TRUCK,
            'source' => $warehouseBox->sourceFrom(),
            'user_id' => null
        ]);

        $response = $this->adminSignIn()->json('PATCH', 'admin/return-plan-entries/warehouse', [
            'isTruck' => $isTruck,
            'isInboundFirst' => false,
            'tracking' => $tracking,
            'barcodes' => $barcodes,
            'unExistBarcodes' => $unExistBarcodes
        ]);
        $response->assertStatus(200);

        $response->assertJsonFragment([
            'container_id' => $bulkWarehouseStorage->refresh()->join_container_id
        ]);

        // 断言出库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $bulkCommodity->id)
            ->latest()
            ->first();
        $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY, $log->change_method);
        $this->assertEquals(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(22, $log->add_quantity);
        $this->assertEquals(0, $log->before_quantity);
        $this->assertEquals(22, $log->after_quantity);
        $this->assertEquals($bulkCommodity->user_id, $log->user_id);
        $this->assertNotNull($log->entry_id);
        $this->assertNotNull($log->entry_no);

        // 断言库存
        $bulkCommodity->refresh();
        $this->assertEquals(22, $bulkCommodity->availableCount($warehouseId));
    }

    /**
     * 测试当用户创建了计划时，能记到费用
     */
    public function testCanChargeWhenUserCreatedPlan()
    {
        $this->mockMessageServer();
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create([
            'user_id' => 80000,
        ]);
        $returnPlanEntry->state = 'confirmed';
        $returnPlanEntry->save();

        $bulkCommodities = [];
        for ($i = 0; $i < 5; $i++) {
            $bulkCommodities[] = factory(BulkCommodity::class)->create([
                'user_id' => 80000,
            ]);
        }
        $returnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlanEntry->id,
        ]);
        $barCodes = [];
        for ($i = 0; $i < 5; $i++) {
            factory(ReturnPlanEntryBoxItem::class)->create([
                'box_id' => $returnPlanEntryBox->id,
                'commodity_id' => $bulkCommodities[$i]->id,
                'count' => 1
            ]);
            $barCodes[] = [
                'barcode' => $bulkCommodities[$i]->barcode,
                'count' => 1,
                'height' => $bulkCommodities[$i]->height,
                'length' => $bulkCommodities[$i]->length,
                'width' => $bulkCommodities[$i]->width,
                'weight' => $bulkCommodities[$i]->weight,
            ];
        }
        // box2 用于测试多次入库
        $returnPlanEntryBox2 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlanEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $returnPlanEntryBox2->id,
            'commodity_id' => $bulkCommodities[0]->id,
            'count' => 1
        ]);
        $response = $this->adminSignIn()->json('PATCH', 'admin/return-plan-entries/warehouse', [
            'isTruck' => false,
            'isInboundFirst' => true,
            'tracking' => $returnPlanEntryBox->trackingNumber,
            'barcodes' => $barCodes,
            'unExistBarcodes' => []
        ]);
        $response->assertStatus(200);
        $priceTable = $returnPlanEntryBox->refresh()->price_table;
        $this->assertEquals($priceTable['sum'], 2.8); //上架5个产品，每个产品数量1个，所有费用应为 $2.8

        // 因为是按照 box 计费，那么上架box2时，应该也记到费用
        $response = $this->adminSignIn()->json('PATCH', 'admin/return-plan-entries/warehouse', [
            'isTruck' => false,
            'isInboundFirst' => true,
            'tracking' => $returnPlanEntryBox2->trackingNumber,
            'barcodes' => [[
                'barcode' => $bulkCommodities[0]->barcode,
                'count' => 1,
                'height' => $bulkCommodities[0]->height,
                'length' => $bulkCommodities[0]->length,
                'width' => $bulkCommodities[0]->width,
                'weight' => $bulkCommodities[0]->weight,
            ]],
            'unExistBarcodes' => []
        ]);
        $response->assertStatus(200);
        $priceTable = $returnPlanEntryBox2->refresh()->price_table;
        //上架一个产品，数量1个，所有费用应为 $0.5 （优先入库费用0.2 + 清点费0.3 ，没有品类费）
        $this->assertEquals($priceTable['sum'], 0.5);

        // 打印 label
        $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/print-label/' . $returnPlanEntry->id . '/1');
        $response->assertStatus(302);
        $returnPlanEntry->getSortImage($returnPlanEntry->boxes[0], true);
    }

    /**
     * 用户直接上架时，能记到费用
     */
    public function testCanChargeWhenPutAwayDirect()
    {
        $this->mockMessageServer();
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);
        $this->mockDispatch([], [$container->toArray()]);
        $barCodes = [];
        for ($i = 0; $i < 5; $i++) {
            $bulkCommodity = factory(BulkCommodity::class)->create([
                'user_id' => 80000,
                'barcode' => 'random_barcode' . $i
            ]);
            $barCodes[] = [
                'barcode' => $bulkCommodity->barcode,
                'count' => 1,
                'height' => $bulkCommodity->height,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'weight' => $bulkCommodity->weight,
            ];
        }
        $tracking = Str::random();
        $response = $this->adminSignIn()->json('PATCH', 'admin/return-plan-entries/warehouse', [
            'isTruck' => false,
            'isInboundFirst' => true,
            'tracking' => $tracking,
            'barcodes' => $barCodes,
            'unExistBarcodes' => []
        ]);
        $response->assertStatus(200);
        $box = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
        $this->assertEquals($box->price_table['sum'], 2.8); //上架5个产品，每个产品数量1个，所有费用应为 $2.8
    }

    /**
     * @return void
     */
    public function testSearchSuccess()
    {
        $entry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entry->state = ReturnPlanEntry::STATE_CHECKING;
        $entry->save();

        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id
        ]);

        $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/search', [
            'query1' => $box->trackingNumber,
            'query2' => $box->trackingNumber,
        ]);
        $response->assertStatus(200);
        $response->assertSee($box->trackingNumber);
    }

    /**
     * @return void
     */
    public function testSearchWarehouseNotMatch()
    {
        $entry = factory(ReturnPlanEntry::class)->create([
            // 退仓入库单仓库设置为 2，管理员默认仓库为 1
            'warehouse_id' => 2
        ]);

        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id
        ]);

        $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/search', [
            'query1' => $box->trackingNumber,
            'query2' => $box->trackingNumber,
        ]);
        $response->assertStatus(422);
    }

    /**
     * 扫描的商品不在用户创建的计划中
     * @return void
     */
    public function testWarehousePlanCommodityNotInPlanFail()
    {
        $this->mockMessageServer();
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'barcode' => 'X0039LDC5X',
            'user_id' => 80000,
        ]);

        $boxItem = factory(ReturnPlanEntryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id
        ]);

        $returnPlanEntry = $boxItem->box->entry;
        $returnPlanEntry->state = ReturnPlanEntry::STATE_CONFIRMED;
        $returnPlanEntry->user_id = 80000;
        $returnPlanEntry->save();

        factory(BulkStorageBox::class)->create();
        $warehouseId = 1;
        $isTruck = true;
        $tracking = $boxItem->box->trackingNumber;
        $barcodes = array(
            0 =>
                array(
                    'barcode' => $bulkCommodity->barcode,
                    'count' => 22,
                    'height' => '14.00',
                    'length' => '90.00',
                    'width' => '48.00',
                    'weight' => '10500.00',
                    'return_scan' => 1,
                ),
        );
        $unExistBarcodes = [];
        $warehouseBox = BulkWarehouseBox::build(
            $barcodes,
            $warehouseId,
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            $tracking,
            $unExistBarcodes,
            $isTruck
        );
        factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_TRUCK,
            'source' => $warehouseBox->sourceFrom(),
            'user_id' => null
        ]);

        $bulkCommodity2 = factory(BulkCommodity::class)->create([
            'barcode' => 'X0039LDC5X0001',
            'user_id' => 80000,
        ]);

        $barcodes[] = [
            'barcode' => $bulkCommodity2->barcode,
            'count' => 23,
            'height' => '14.00',
            'length' => '90.00',
            'width' => '48.00',
            'weight' => '10500.00',
            'return_scan' => 1,
        ];

        $response = $this->adminSignIn()->json('PATCH', 'admin/return-plan-entries/warehouse', [
            'isTruck' => $isTruck,
            'isInboundFirst' => false,
            'tracking' => $tracking,
            'barcodes' => $barcodes,
            'unExistBarcodes' => $unExistBarcodes
        ]);
        $response->assertStatus(422);
        $response->assertSee('\u8be5\u5546\u54c1\u4e0d\u5728\u7528\u6237\u521b\u5efa\u7684\u9000\u4ed3\u8ba1\u5212\u4e2d\uff1a\u6761\u7801 ' . $bulkCommodity2->barCode);
    }
}
