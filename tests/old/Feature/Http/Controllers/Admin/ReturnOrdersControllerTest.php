<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\InboundOrderStocktake;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ReturnOrdersController.php
 */
class ReturnOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @group ReturnOrdersControllerTest-testPutAway
     * @return void
     */
    public function testPutAway()
    {
        $bodyList = array(
            0 =>
                array(
                    'queryOrderId1' => 'R826932303240001',
                    'queryOrderId2' => 'R826932303240001',
                    'commit' => 'commit',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-orders/put-away
             * method = GET
             * body = [{"queryOrderId1":"R826932303240001","queryOrderId2":"R826932303240001","commit":"commit"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', $body);
            $response->assertStatus(200);
        }
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        //构造一条存在清点的退件，验证是否存在返回 stocktake
        $returnOrder = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER,
            'source_id' => $orderItem->id,
        ]);
        $body = [
            'queryOrderId1' => $returnOrder->orderId,
            'commit' => 'commit',
        ];
        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', $body);
        $response->assertStatus(200);
        $resData = json_decode($response->getContent(), true);
        $stockTakeData = $resData['data'][0]['stocktake'] ?? null;
        $stockTakeItemData = $resData['data'][0]['orderable']['items'][0]['stocktake'] ?? null;
        $this->assertNotNull($stockTakeData);
        $this->assertNotNull($stockTakeItemData);
        $this->assertEquals($stockTake->id, $stockTakeData['id']);
        $this->assertEquals($stockTake->id, $stockTakeItemData['id']);

        // 订单所属仓库与当前登录仓库不一致
        $returnOrder->warehouse_id = $returnOrder->warehouse_id + 1;
        $returnOrder->save();

        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', $body);
        $response->assertStatus(422)
            ->assertExactJson([
                // @codingStandardsIgnoreLine
                'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
                'code' => 422,
            ]);

        // tracking 无效
        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', ['queryOrderId1' => 'xxxw432432lkjlksjdfsd']);
        $response->assertStatus(422)
            ->assertExactJson([
                // @codingStandardsIgnoreLine
                'message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, 'GF' 开头, 'UUS' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。",
                'code' => 422,
            ]);

        // queryOrderId1 缺失 - 验证必填字段
        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', []);
        $response->assertStatus(400)
            ->assertExactJson([
                // @codingStandardsIgnoreLine
                'message' => 'query order id1 字段必须填写',
                'code' => 400,
            ]);

        // commit 为空时，返回 queryOrderId1 和空 items
        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', ['queryOrderId1' => 'R826932303240001']);
        $response->assertStatus(200);
        $resData = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('queryOrderId1', $resData['data']);
        $this->assertArrayHasKey('items', $resData['data']);
        $this->assertEmpty($resData['data']['items']);
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680311114744',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680311114744',
                    'perPage' => '50',
                    'page' => '1',
                    'queryOrderId' => 'R826932303240001',
                ),
            2 =>
                array(
                    'g' => '1680311114744',
                    'perPage' => '50',
                    'page' => '1',
                    'queryOrderId' => 'R826932303240001',
                    'warehouseId' => '11',
                ),
            3 =>
                array(
                    'g' => '1680437100810',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => '80000',
                    'warehouseId' => '1',
                    'queryState' => 'finished',
                ),
            4 =>
                array(
                    'g' => '1682042286252',
                    'perPage' => '50',
                    'page' => '1',
                    'queryOrderId' => null,
                    'warehouseId' => '3',
                    'queryUserId' => '82502',
                    'queryState' => 'finished',
                ),
            5 =>
                array(
                    'g' => '1682042286252',
                    'perPage' => '50',
                    'page' => '1',
                    'queryOrderId' => null,
                    'warehouseId' => '3',
                    'queryUserId' => '82502',
                    'reference' => 'sdfsdlkjfsdlkj',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-orders
             * method = GET
             * body = [{"g":"1680311114744","perPage":"50","page":"1"},{"g":"1680311114744","perPage":"50","page":"1","queryOrderId":"R826932303240001"},{"g":"1680311114744","perPage":"50","page":"1","queryOrderId":"R826932303240001","warehouseId":"11"},{"g":"1680437100810","perPage":"50","page":"1","queryUserId":"80000","warehouseId":"1","queryState":"finished"},{"g":"1682042286252","perPage":"50","page":"1","queryOrderId":null,"warehouseId":"3","queryUserId":"82502","queryState":"finished"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-orders', $body);
            $response->assertStatus(200);
        }
    }

    public function testShow()
    {
        $address = factory(OrderAddress::class)->make();
        $returnOrder = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'price_table' => ['sum' => 1, 'items' => []],
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $returnOrder->shipFrom()->save($address);
        $bodyList = array(
            0 =>
                array(
                    'hideInventory' => 'true',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-orders/483528755428593664
             * method = GET
             * body = [{"hideInventory":"true"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-orders/' . $returnOrder->id, $body);
            $response->assertStatus(200);
        }
    }
}
