<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\Models\SfExpress\SfUser;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use Tests\FeatureTestCase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\DB;
use App\OutboundOrderBox;
use App\PackingMaterial;
use App\OutboundOrderBoxItem;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use App\Models\WarehouseStorageCommodityBacklog;
use App\AdminUser;
use App\BackendTask;
use App\Helper;
use App\Jobs\Kafka\AdminBulkOutboundOrderGetLabels;
use App\Jobs\Temu\CustomerLabelOrderDeleteStatus;
use App\Jobs\Temu\OrderDeleteStatus;
use App\Jobs\Tiktok\CustomerLabelOrderRequestCancel;
use App\Jobs\Tiktok\OrderRequestCancel;
use App\Jobs\SfExpress\SfTransferOrderDeleteStatus;
use App\Jobs\SfExpress\SfCustomerLabelOrderDeleteStatus;
use App\Models\Async\ExportOrder;
use App\Models\SfExpress\SfTransferOrder;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\ShippingOrder;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrderPickingBatch;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;
use Lauthz\Facades\Enforcer;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    private $adminUser;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->adminUser = AdminUser::query()->find(1);
    }

    public function testIndexSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'shop_name' => 'abc',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', ['warehouseId' => $order->warehouse_id])
        );

        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
    }

    /**
     * 请求参数校验
     */
    public function testIndexWhenRequestValidation()
    {
        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'exportExcel' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']); // @codingStandardsIgnoreLine

        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'isTransport' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('is transport 必须是数字', $content['message']); // @codingStandardsIgnoreLine

        // 验证时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
                'queryDateRange' => $key
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $response->assertOk();
    }

    /**
     * 是否多单筛选
     */
    public function testIndexWhenFilterMultiOrder()
    {
        $singleOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'item_count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $singleOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $singleOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $multiOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'item_count' => 2,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $multiOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $multiOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'queryIsMultiOrder' => false,
                'warehouseId' => $singleOrder->warehouse_id,
            ])
        );
        $response->assertSee((string)$singleOrder->id)
            ->assertDontSee((string)$multiOrder->id);

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'queryIsMultiOrder' => 'true',
                'warehouseId' => $multiOrder->warehouse_id,
            ])
        )->assertStatus(200);

        $response->assertDontSee((string)$singleOrder->id)
            ->assertSee((string)$multiOrder->id);
    }

    /**
     * host 端默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $order = factory(OutboundOrder::class)->create([
            'created_at' => now()->subMonths(4),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'warehouseId' => $order->warehouse_id,
        ]));

        $response->assertDontSee($order->orderId);
    }

    /**
     * sku 筛选不受三个月限制
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $order = factory(OutboundOrder::class)->create([
            'created_at' => now()->subMonths(4),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);

        $order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'SKU' => $commodity->SKU,
            'warehouseId' => $order->warehouse_id,
        ]));

        $response->assertSee($order->orderId);
    }



    public function testSubBoxSuccess()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $this->mockMessageServer();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);

        factory(PackingMaterial::class, 3)->create();

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'transfer',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $box = factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);

        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $storageBox->id,
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
        ]);
        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $commodityWarehouse = $commodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        $bulkOutboundOrder->runEvent('confirming');

        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483523607931260928/sub-box
             * method = POST
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/sub-box', $body);
            $response->assertStatus(200);
        }
    }
    /**
     * @return void
     */
    public function testGetLabelSuccess()
    {
        Queue::fake();
        $bodyList = array(
            0 =>
                array(),
        );
        putenv("KAFKA_ENABLE=true");
        $address = factory(OrderAddress::class)->make();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $bulkOutboundOrder->shipTo()->save($address);
        factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483841504696209408/get-label
             * method = POST
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/get-label', $body);
            //服务不可用，请联系物流渠道
            $response->assertStatus(422);
        }
    }

    /**
     * @return void
     */
    public function testSearchSuccess()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->user->default_warehouse
        ]);
        $outboundOrder->state = OutboundOrder::STATE_SORTED;
        $outboundOrder->save();
        $bodyList = array(
            0 =>
                array(
                    'query1' => $outboundOrder->orderId,
                    'query2' => $outboundOrder->orderId,
                    'query3' => $outboundOrder->orderId,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/search
             * method = GET
             * body = [{"query1":"9632080400654902070400396443702880","query2":"396443702880"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/search', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChangeShippingChannelSuccess()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'commit' => 'commit',
                    'orderId' => $outboundOrder->orderId,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/change-shipping-channel
             * method = GET
             * body = [{"commit":"commit","orderId":"9374810912401901906747"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', $body);
            $response->assertStatus(200);
        }

        // 断言大宗订单不支持变更渠道
        $outboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', [
            'commit' => 'commit',
            'orderId' => $outboundOrder->orderId,
        ]);
        $response->assertStatus(400);
        $this->assertEquals('该类型的订单不支持变更渠道：bill_to_third', $response->json('message'));

        // 订单所属仓库与登录用户仓库不一致
        $outboundOrder->warehouse_id = $outboundOrder->warehouse_id + 1;
        $outboundOrder->save();

        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', [
            'commit' => 'commit',
            'orderId' => $outboundOrder->orderId,
        ]);

        $response->assertStatus(422)
            ->assertExactJson([
                'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
                'code' => 422,
            ]);

        // 语言切换成英文
        app()->setLocale('en_US');
        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', [
            'commit' => 'commit',
            'orderId' => $outboundOrder->orderId,
        ]);

        // dd($response->json());
        $response->assertStatus(422)
            ->assertExactJson([
                'message' => 'Order warehouse does not match current admin warehouse, operation prohibited.',
                'code' => 422,
            ]);
    }

    /**
     * @return void
     */
    public function testChangeOrderShippingChannelSuccess()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'newChannelKey' => 'DHL_EC_EXP',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/483115014249648128/change-shipping-channel
             * method = PATCH
             * body = [{"newChannelKey":"DHL_EC_EXP"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $outboundOrder->id . '/change-shipping-channel', $body);
            $response->assertStatus(200);
        }

        // 断言大宗订单不支持变更渠道
        $outboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $outboundOrder->id . '/change-shipping-channel', [
            'newChannelKey' => 'DHL_EC_EXP',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('该类型的订单不支持变更渠道bill_to_third', $response->json('message'));
    }

    /**
     * @return void
     */
    public function testIndexWhenMultipleScenarios()
    {
        $order = \factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $order->delete();

        $bodyList = array(
            0 =>
                array(
                    'g' => '1680310939554',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680310939554',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => '1Z585F520320821475',
                ),
            2 =>
                array(
                    'g' => '1680310939554',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => '1Z585F520320821475',
                    'warehouseId' => '2',
                ),
            3 =>
                array(
                    'g' => '1680484768921',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => '81672',
                    'warehouseId' => null,
                    'queryState' => 'sorted',
                ),
            4 =>
                array(
                    'g' => '1680485236176',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => null,
                    'warehouseId' => '2',
                    'queryUserId' => '81595',
                    'queryState' => 'sorted',
                ),
            5 =>
                array(
                    'g' => '1680573104255',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => null,
                    'warehouseId' => null,
                    'queryDateRange' => '2023-02-23 - 2023-04-04',
                    'queryUserId' => '82294',
                    'queryState' => 'finished',
                ),
            6 =>
                array(
                    'g' => '1681700389635',
                    'perPage' => '20',
                    'page' => '1',
                    'queryMultiOrderId' => 'O818522304130008',
                    'warehouseId' => '11',
                    'SKU' => '51510C-C-1',
                    'queryState' => 'sorted',
                    'search-multiEquals-orderId' => null,
                    'search-equals-type' => null,
                ),
            7 =>
                array(
                    'queryState' => 'deleted',
                    'exportExcel' => 1,
                    'queryUserId' => 80000,
                    'warehouseId' => 1,
                    'orderType' => $order->orderType,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders
             * method = GET
             * body = [{"g":"1680310939554","perPage":"50","page":"1"},{"g":"1680310939554","perPage":"50","page":"1","queryMultiOrderId":"1Z585F520320821475"},{"g":"1680310939554","perPage":"50","page":"1","queryMultiOrderId":"1Z585F520320821475","warehouseId":"2"},{"g":"1680484768921","perPage":"50","page":"1","queryUserId":"81672","warehouseId":null,"queryState":"sorted"},{"g":"1680485236176","perPage":"50","page":"1","queryMultiOrderId":null,"warehouseId":"2","queryUserId":"81595","queryState":"sorted"},{"g":"1680573104255","perPage":"50","page":"1","queryMultiOrderId":null,"warehouseId":null,"queryDateRange":"2023-02-23 - 2023-04-04","queryUserId":"82294","queryState":"finished"},{"g":"1681700389635","perPage":"20","page":"1","queryMultiOrderId":"O818522304130008","warehouseId":"11","SKU":"51510C-C-1","queryState":"sorted","search-multiEquals-orderId":null,"search-equals-type":null}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShowSuccess()
    {
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create();
        $outboundOrder->shipTo()->save($address);
        $bodyList = array(
            0 =>
                array(),
            1 =>
                array(
                    'json' => 'true',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/478436040080756736
             * method = GET
             * body = [[],{"json":"true"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    public function testDestroySuccess()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/478750619302236160
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/outbound-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 测试是否多单筛选
     */
    public function testIndexWhenMultiOrder()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        // whj-notice: 正常更新了 item_count 后再打开
        //        $this->adminSignIn()->json('GET', '/admin/outbound-orders', [
        //            'queryIsMultiOrder' => 'true'
        //        ])->assertOk()->assertSee($order->id);
        //        $this->adminSignIn()->json('GET', '/admin/outbound-orders', [
        //            'queryIsMultiOrder' => 'false'
        //        ])->assertOk()->assertDontSee($order->id);
    }

        /**
     * @return void
     */
    public function testChangeStateSuccess()
    {
        DB::enableQueryLog();// 开启日志支持
        $this->mockMessageServer();
        $bulkOutboundOrders = [];

        for ($a = 0; $a <= 1; $a++) {
            $commodity = factory(Commodity::class)->create();
            $container = factory(WarehouseStorage::class)->create([
                'warehouse_id' => 1,
                'type' => WarehouseStorage::TYPE_BOX,
                'user_id' => 80000,
                'storage_area' => Warehouse::AREA_RACK,
                'commodity_id' => $commodity->id,
                'maxcount' => 1000,
                'is_transport' => false,
            ]);
            factory(WarehouseStorageHistory::class)->create([
                'container_id' => $container->id,
                'released_at' => null,
                'user_id' => 80000
            ]);
            $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
                'container_id' => $container->id,
            ]);
            $batch = factory(WarehouseStorageBoxCommodity::class)->create([
                'commodity_id' => $commodity->id,
                'box_id' => $bulkStorageBox->id,
                'mounted_count' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $container->container_id,
                'warehouse_id' => 1,
            ]);
            $container->take_batch_id = $batch->id;
            $container->take_batch_time = $batch->put_on_at;
            $container->save();

            $this->commodityWarehouseCreateOrUpdate([
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ]);

            $bulkOutboundOrder = factory(OutboundOrder::class)->create([
                'order_type' => OutboundOrder::TYPE_TRANSFER,
                'warehouse_id' => 1,
                'user_id' => 80000,
                'shipping_channel_key' => null,
            ]);

            $bulkOutboundOrder->shipTo()->create();

            $bulkOutboundOrder->items()->create([
                'commodity_id' => $commodity->id,
                'count' => 1,
            ]);

            // 先要锁定库存，生成下架方案，才能正常出库
            $bulkOutboundOrder->runEvent('confirming');
            $box = factory(OutboundOrderBox::class)->create([
                'order_id' => $bulkOutboundOrder->id,
                'base_shipping_charge' =>  1,
            ]);
            $boxItem = factory(OutboundOrderBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $commodity->id,
                'count' => 1,
            ]);
            $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
            $bulkOutboundOrder->save();
            $bulkOutboundOrder->runEvent('confirming');

            $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SHIP;
            $bulkOutboundOrder->save();
            $bulkOutboundOrders[] = $bulkOutboundOrder->id;
        }


        $bulkOutboundOrder->price_table = [
            'items' => [
                [
                    'name' => '处理费',
                    'base' => 100,
                    'operation' => [
                        'discount' => [
                            'value' => null,
                            'operator' => '*'
                        ]
                    ],
                    'addtion' => [],
                    'logMeta' => [],
                    'price' => 100.0
                ]
            ],
            'sum' => 100.0
        ];
        $bulkOutboundOrder->save();

        $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $bulkOutboundOrders[0] . '/change-state', [
            'event' => 'confirm-ship',
        ]);
        $response->assertStatus(200);
    }

    public function testGetLabelsSuccess()
    {
        Queue::fake();
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        putenv("KAFKA_ENABLE=true");
        $this->mockUserPanel([]);

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
        ]);

        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/get-labels', $body);
            $response->assertStatus(200);
        }
    }

    public function testPrintPickListSuccess()
    {
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        $this->mockUserPanel([]);
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL
        ]);
        $bulkOutboundOrder->state = $bulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483623629008015360/print-pick-list
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgwNDk5OTU0LCJleHAiOjE2ODA1ODYzNTQsIm5iZiI6MTY4MDQ5OTk1NCwianRpIjoiZTNXWmNLYmRBVWx5Q2VWSiIsInN1YiI6IjM1MDM1MTQwNzgzMDAxNjAwMCIsInBydiI6ImQ0NWY0ZGI2ODhjYjdlY2U5NzI2NWZhZGEwY2NhYmE5YTVjMWI3ZGYifQ._TeZSsXmyU12wwLwf6bmGGWIEdhfU1j7dQReQXqAJXc","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/print-pick-list', $body);
            $response->assertStatus(422);
        }
    }

    public function testPrintPickListWhenNoBacklogFound()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER
        ]);
        $bulkOutboundOrder->state = $bulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/print-pick-list');
        $response->assertStatus(422);
        $response->assertExactJson([
            'code' => 0,
            'message' => Helper::trans("outbound-orders.print-pick-list.no-backlog-found"),
        ]);
    }

    /**
     * @return void
     */
    public function testPrintSubBoxListSuccess()
    {
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        $this->mockUserPanel([]);
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER // 批量中转才有箱子
        ]);
        $bulkOutboundOrder->state = $bulkOutboundOrder::STATE_WAITING_FOR_TRACKING;
        $bulkOutboundOrder->save();
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483563243667853312/print-subbox-list
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgwNDk5OTU0LCJleHAiOjE2ODA1ODYzNTQsIm5iZiI6MTY4MDQ5OTk1NCwianRpIjoiZTNXWmNLYmRBVWx5Q2VWSiIsInN1YiI6IjM1MDM1MTQwNzgzMDAxNjAwMCIsInBydiI6ImQ0NWY0ZGI2ODhjYjdlY2U5NzI2NWZhZGEwY2NhYmE5YTVjMWI3ZGYifQ._TeZSsXmyU12wwLwf6bmGGWIEdhfU1j7dQReQXqAJXc","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/print-subbox-list', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStoreAddtionPriceSuccess()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'price' => 76.8,
                    'name' => '附加换标费',
                    'remark' => '附加换标费',
                    'charge_name' => '处理费',
                ),
            1 =>
                array(
                    'name' => '包材',
                    'price' => 3,
                    'charge_name' => '处理费',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483893319324274688/store-addtion-price
             * method = PATCH
             * body = [{"price":76.8,"name":"\u9644\u52a0\u6362\u6807\u8d39","remark":"\u9644\u52a0\u6362\u6807\u8d39","charge_name":"\u5904\u7406\u8d39"},{"name":"\u5305\u6750","price":3,"charge_name":"\u5904\u7406\u8d39"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/store-addtion-price', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroyAddtionPriceSuccess()
    {
        $priceTable = [
            "处理费" => [
                [
                    "name" => "附加换标费",
                    "base" => 76.8,
                    "remark" => "附加换标费",
                    "operation" => [],
                    "price" => 76.8,
                ],
                [
                    "name" => "包材",
                    "base" => 3,
                    "remark" => null,
                    "operation" => [],
                    "price" => 3,
                ],
            ]
        ];
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'addtion_price_table' => $priceTable,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'charge_name' => '处理费',
                    'name' => '包材',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/477411850514993152/destroy-addtion-price
             * method = PATCH
             * body = [{"charge_name":"\u5904\u7406\u8d39","name":"\u81ea\u63d0"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/destroy-addtion-price', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testCheckInventoriesSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'ids' => $bulkOutboundOrder->id,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/check-inventories
             * method = GET
             * body = [{"ids":"482720981262143488,482719727723089920,482719075286519808"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/check-inventories', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdateSuccess()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'tray_count' => 0,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/482421623274737664
             * method = PATCH
             * body = [{"tray_count":0}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $bulkOutboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 分箱、库存不足失败
     */
    public function testSubBoxWhenLackStockFail()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $this->mockMessageServer();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);

        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'transfer',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY,
        ]);
        $box = factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity2->id,
            'count' => 1,
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY,
        ]);

        $box2 = factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);

        factory(OutboundOrderBoxItem::class)->create([
            'box_id' => $box2->id,
            'commodity_id' => $commodity2->id,
            'count' => 1,
        ]);

        // 模拟几个业务类型的下架方案
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'warehouse_id' => $bulkOutboundOrder->warehouse_id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'source_id' => 123456789012345,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'warehouses_storages_id' => factory(WarehouseStorage::class)->create(),
        ]);

        factory(WarehouseStorageCommodityBacklog::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'warehouse_id' => $bulkOutboundOrder->warehouse_id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'source_id' => 543210987654321,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'warehouses_storages_id' => factory(WarehouseStorage::class)->create(),
        ]);

        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483523607931260928/sub-box
             * method = POST
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/sub-box', $body);

            $response->assertStatus(422);
            $responseContent = $response->json();
            $this->assertStringContainsString('订单 item BarCode ： ' . $commodity->barcode . ' 锁定库存失败，需要数量 1 ， 锁定状态 无货 ， 库存详情：总库存 0 ， 可用库存 0 ， 锁定数量 0 ， 其他业务锁定情况：commodity_discard: 123456789012345，锁定数量：1;outbound: 543210987654321，锁定数量：1;', $responseContent['message']);
            $this->assertStringContainsString('订单 item BarCode ： ' . $commodity2->barcode . ' 锁定库存失败，需要数量 1 ， 锁定状态 无货 ， 库存详情：总库存 0 ， 可用库存 0 ， 锁定数量 0 ， 其他业务锁定情况：', $responseContent['message']);
        }
    }

    /**
     * 分箱、非大宗订单失败
     */
    public function testSubBoxWhenNotBulkOtderFail()
    {
        $this->mockMessageServer();

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'outbound_order',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/sub-box');
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '订单类型：' . $bulkOutboundOrder->order_type . ' 不支持分箱',
            'code' => 0
        ]);
    }

    /**
     * getLabel、非大宗订单失败
     */
    public function testGetLabelWhenNotBulkOrderFail()
    {
        $this->mockMessageServer();

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'outbound_order',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/get-label');
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '订单类型：' . $bulkOutboundOrder->order_type . ' 不支持该操作',
            'code' => 0
        ]);
    }

    /**
     * getLabels、非大宗订单失败
     */
    public function testGetLabelsWhenNotBulkOrderFail()
    {
        $this->mockMessageServer();

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'outbound_order',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/get-labels');
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '订单类型：' . $bulkOutboundOrder->order_type . ' 不支持该操作',
            'code' => 0
        ]);
    }

        /**
     * 小包出库搜索 - 成功
     * @group OutboundOrders3
     */
    public function testSearchWhenMultipleConditionsSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $commodity = factory(Commodity::class)->create();
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->orderId,
                'query2' => $order->orderId,
                'query3' => $order->orderId,
            ])
        );
        $response->assertOk();
        $data = $response->json();
        $this->assertEquals($data['data']['width'], $order->width);
        $this->assertEquals($data['data']['length'], $order->length);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertArrayHasKey('ship_to', $data['data']);

        // tracking 搜索 34 位
        $order->tracking_no = str_pad(random_int(1, 999), 34, '0', STR_PAD_LEFT);
        $order->save();
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->tracking_no,
                'query2' => $order->tracking_no,
                'query3' => $order->tracking_no,
            ])
        );

        $response->assertOk();
        $data = $response->json();
        $this->assertEquals($data['data']['width'], $order->width);
        $this->assertEquals($data['data']['length'], $order->length);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertArrayHasKey('ship_to', $data['data']);

        // tracking 搜索，半年之前的订单
        $order->created_at = Carbon::now()->subMonths(7);
        $order->save();

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->tracking_no,
                'query2' => $order->tracking_no,
                'query3' => $order->tracking_no,
            ])
        );
        $response->assertStatus(422);
        // @codingStandardsIgnoreLine
        $response->assertSee('未找到订单记录');

        // 订单所属仓库与当前登录用户仓库不一致
        $order->created_at = Carbon::now();
        $order->warehouse_id = $order->warehouse_id + 1;
        $order->save();

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->tracking_no,
                'query2' => $order->tracking_no,
                'query3' => $order->tracking_no,
            ])
        );

        $response->assertStatus(422);
        $response->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
            'code' => 422,
        ]);
    }
    /**
     * 小包出库搜索失败 - 出库单状态不正确
     * @group OutboundOrders4
     */
    public function testSearchWhenWrongStateFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->orderId,
                'query2' => $order->orderId,
                'query3' => $order->orderId,
            ])
        )->assertStatus(422)
        // @codingStandardsIgnoreLine
        ->assertSeeText('订单状态不正确，该订单状态为');
    }

    /**
     * 小包出库搜索失败 - tracking 校验失败
     * @group OutboundOrders4
     */
    public function testSearchWhenWrongTrackingFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);

        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => 'xxbbdsfsdfdsfsd32423',
            ])
        )->assertStatus(422)
        ->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, 'GF' 开头, 'UUS' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。",
            'code' => 422,
        ]);
    }

    /**
     * 小包出库分批作废订单 - 成功
     * @group OutboundOrders
     */
    public function testSpreadBatchDeleteSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $this->adminSignIn()->deleteJson(
            route('admin.outbound-orders.spread-batch-delete'),
            [
                'ids' => [$order->id],
                'queryState' => OutboundOrder::STATE_DRAFT
            ]
        )->assertStatus(200);
    }


    /**
     * 小包出库查看订单 - 成功
     * @group OutboundOrders
     */
    public function testShowWhenWithRelationsSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user_id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.show', ['outbound_order' => $order->id])
        );
        $response->assertStatus(200)
            ->assertSee($order->id)
            ->assertSee($address->id);
        $data = $response->json('data');
        // 断言有 ship_to 和 items
        $this->assertArrayHasKey('ship_to', $data);
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
    }

    /**
     * 小包出库完成分拣 - 成功
     * @group OutboundOrders
     */
    public function testFinishSortSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $robotOrderJobTask = \factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id
        ]);
        $batchOutboundOrder = $robotOrderJobTask->job->batchOutboundOrder;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(200);

        $order->refresh();
        $this->assertEquals(OutboundOrder::STATE_SORTED, $order->state);

        $robotOrderJobTask->refresh();
        $batchOutboundOrder->refresh();
        $this->assertEquals(RobotOrderJob::STATE_MANUAL_SORTED, $robotOrderJobTask->job->state);
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);

        // 混合拣货
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $hybridPickingOrderJobTask = \factory(HybridPickingOrderJobTask::class)->create([
            'orderable_id' => $order->id
        ]);
        $batchOutboundOrder = $hybridPickingOrderJobTask->job->batchOutboundOrder;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_HYBRID;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(200);

        $order->refresh();
        $this->assertEquals(OutboundOrder::STATE_SORTED, $order->state);

        $hybridPickingOrderJobTask->refresh();
        $batchOutboundOrder->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_MANUAL_SORTED, $hybridPickingOrderJobTask->job->state);
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
        
        // 验证 manualSortedEvent 事件日志已创建
        $this->assertDatabaseHas('hybrid_picking_order_job_event_logs', [
            'jobable_type' => HybridPickingOrderJob::class,
            'jobable_id' => $hybridPickingOrderJobTask->job->id,
            'event_name' => 'MANUAL_SORTED',
            'originator' => 'ZIPTO'
        ]);
    }

    /**
     * 小包出库完成分拣 - fail
     * @group OutboundOrders
     */
    public function testFinishSortWhenAlreadySortedFail()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(422);
        $response->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => '该订单已完成分拣，请勿重复操作',
            'code' => 0
        ]);
    }

    /**
     * 小包出库完成分拣 - 订单已作废 fail
     * @group OutboundOrders
     */
    public function testFinishSortWhenOrderDestroyedFail()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $order->delete();
        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(422);
        $response->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => '未找到订单记录',
            'code' => 0
        ]);
    }

    /**
     * 小包出库作废订单 - 成功
     * @group OutboundOrders
     */
    public function testDestroyWhenWithJobsSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $robotOrderJobTask = \factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id
        ]);
        $robotOrderJobTask->job->state = RobotOrderJob::STATE_FAILED;
        $robotOrderJobTask->job->save();
        $batchOutboundOrder = $robotOrderJobTask->job->batchOutboundOrder;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $order->id])
        );

        $response->assertStatus(200);

        $order->refresh();
        $this->assertNotNull($order->deleted_at);

        $robotOrderJobTask->refresh();
        $this->assertEquals(RobotOrderJob::STATE_DESTROYED, $robotOrderJobTask->job->state);
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);

        // 有混合拣货作业的订单作废
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $hybridPickingOrderJobTask = \factory(HybridPickingOrderJobTask::class)->create([
            'orderable_id' => $order->id
        ]);
        $hybridPickingOrderJobTask->job->state = HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL;
        $hybridPickingOrderJobTask->job->save();
        $batchOutboundOrder = $hybridPickingOrderJobTask->job->batchOutboundOrder;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_HYBRID;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $order->id])
        );

        $response->assertStatus(200);

        $order->refresh();
        $this->assertNotNull($order->deleted_at);

        $hybridPickingOrderJobTask->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_DESTROYED, $hybridPickingOrderJobTask->job->state);
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
    }


    /**
     * 小包出库查看列表 - 导出 - 成功
     * @group OutboundOrders111
     * @group ExcelExport
     */
    public function testIndexWhenExportExcelSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user_id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id'   => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id'   => $commodity['id'],
            'count'          => 1,
        ]);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', ['exportExcel' => true])
        );
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
        $taskId = $responseArray['data']['id'];
        // 插入到确认出库单 ID 表
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post('/async-excel-writer-task-data', [
            'taskId' => $taskId,
            'exportExcel' => true,
            'ids' => $order->id,
            'identifying' => 'AsyncTask',
            'AdminUserId' => $this->adminUser->id,
        ]);
        $response->assertStatus(200);
        // 检查数据是否正确
        $res = ExportOrder::query()->where('task_id', $taskId)
            ->first();
        $this->assertEquals($res->order_ids[0], $order->id);
        // 获取导出订单信息 - 成功
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => $this->adminUser->id
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        $this->assertEquals(1, count($responseArray['data']));
        $this->assertEquals('continue', $responseArray['state']);
        //获取导出订单信息 - 获取完成 应该返回 end
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => $this->adminUser->id
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent2 = $response->getContent();
        $responseArray2 = json_decode($responseContent2, true);
        $this->assertEquals('end', $responseArray2['state']);
    }

    /**
     * 小包出库搜索 - 条码已修改 - 成功
     * @group OutboundOrders2
     */
    public function testSearchWhenBarCodeChangedSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $commodity = factory(Commodity::class)->create();

        // 创建一个合并计划
//        $plan = factory(CommodityPlan::class)->create([
//            'plan_type' => 'merge',
//            'user_id' => $commodity->user_id,
//            'from_commodity_id' => $commodity->id,
//            'state' => 'processed',
//        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->orderId,
                'query2' => $order->orderId,
                'query3' => $order->orderId,
            ])
        );
        $response->assertOk();
        $data = $response->json();
        $this->assertEquals($data['data']['width'], $order->width);
        $this->assertEquals($data['data']['length'], $order->length);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertArrayHasKey('ship_to', $data['data']);

//        $response->assertSee($plan->from_barCode);
//        $response->assertSee($plan->from_SKU);
//        $response->assertSee('old_barCode');
//        $response->assertSee('old_SKU');
    }
    /**
     * Temu订单删除
     * @group Temu
     */
    public function testDestroyWhenTemuOrderSuccess()
    {
        Queue::fake();
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => 80000]);
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $orderList->bulk_outbound_order_id = $bulkOrder->id;
        $orderList->save();

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $bulkOrder->id])
        )->assertOk();
        Queue::assertPushedOn('temu:bulk-order-admin-delete-status', CustomerLabelOrderDeleteStatus::class);

        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => 80000]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $orderList->outbound_order_id = $outboundOrder->id;
        $orderList->save();

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $outboundOrder->id])
        )->assertOk();
        Queue::assertPushedOn('temu:order-admin-delete-status', OrderDeleteStatus::class);
    }

    /**
     * Tk订单删除
     * @group Tiktok
     */
    public function testDestroyWhenTiktokOrderSuccess()
    {
        Queue::fake();
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => 80000, 'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => 80000,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $bulkOrder->id,
        ]);

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $bulkOrder->id])
        )->assertOk();
        Queue::assertPushedOn('tiktok:bulk-order-request-cancel', CustomerLabelOrderRequestCancel::class);

        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => 80000, 'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => 80000,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $outboundOrder->id,
        ]);

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $outboundOrder->id])
        )->assertOk();
        Queue::assertPushedOn('tiktok:order-request-cancel', OrderRequestCancel::class);
    }

    /**
     * SF三方面单订单删除
     * @group SfExpress
     */
    public function testDestroyWhenSfCustomerLabelOrderSuccess()
    {
        Queue::fake();
        $customerLabelOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => ShippingOrder::TYPE_CUSTOMER_LABEL,
        ]);

        // 创建 SfUser
        $sfUser = SfUser::create([
            'user_id' => 80000,
            'company_code' => 'TEST_COMPANY',
            'warehouse_code' => ['TEST_WAREHOUSE'],
        ]);

        SfCustomerLabelOrder::create([
            'outbound_order_id' => $customerLabelOrder->id,
            'sf_user_id' => $sfUser->id,
            'user_id' => 80000,
            'state' => SfCustomerLabelOrder::STATE_DRAFT,
            'transaction_id' => 'TEST_TRANS_' . $customerLabelOrder->id,
            'company_code' => 'TEST_COMPANY',
            'warehouse_code' => 'TEST_WAREHOUSE',
            'erp_order' => 'TEST_ERP_' . $customerLabelOrder->id,
            'shipment_id' => 'TEST_SHIP_' . $customerLabelOrder->id,
            'receiver_name' => 'Test Receiver',
            'receiver_zip_code' => '100000',
            'receiver_address' => 'Test Address',
        ]);

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $customerLabelOrder->id])
        )->assertOk();
        Queue::assertPushedOn('sf-express:customer-label-order-admin-delete-status', SfCustomerLabelOrderDeleteStatus::class);
    }

    /**
     * SF转运单删除
     * @group SfExpress
     */
    public function testDestroyWhenSfTransferOrderSuccess()
    {
        Queue::fake();
        $transferOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => ShippingOrder::TYPE_TRANSFER,
        ]);

        // 创建 SfUser
        $sfUser = SfUser::create([
            'user_id' => 80000,
            'company_code' => 'TEST_COMPANY',
            'warehouse_code' => ['TEST_WAREHOUSE'],
        ]);

        SfTransferOrder::create([
            'outbound_order_id' => $transferOrder->id,
            'sf_user_id' => $sfUser->id,
            'user_id' => 80000,
            'state' => SfTransferOrder::STATE_DRAFT,
            'transaction_id' => 'TEST_TRANS_' . $transferOrder->id,
            'company_code' => 'TEST_COMPANY',
            'warehouse_code' => 'TEST_WAREHOUSE',
            'erp_order' => 'TEST_ERP_' . $transferOrder->id,
            'shipment_id' => 'TEST_SHIP_' . $transferOrder->id,
            'receiver_name' => 'Test Receiver',
            'receiver_zip_code' => '100000',
            'receiver_address' => 'Test Address',
        ]);

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $transferOrder->id])
        )->assertOk();
        Queue::assertPushedOn('sf-express:transfer-order-admin-delete-status', SfTransferOrderDeleteStatus::class);
    }

    /**
     * 小包出库查看列表 - 成功 - 按用户筛选
     * @group OutboundOrders
     */
    public function testIndexWhenFilterByUserSuccess()
    {
        // 使用反射修改运行状态
        $app = app();
        $reflection = new \ReflectionProperty($app, 'isRunningInConsole');
        $reflection->setAccessible(true);
        $originalValue = $reflection->getValue($app);
        $reflection->setValue($app, false);

        // 使用普通管理员
        $adminUser = AdminUser::query()->find(2);
        $warehouseId = $adminUser->default_warehouse;
        $user = User::query()->find(80000);
        $userId = $user->id;

        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
            'user_id' => $userId,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        // 给管理员分配角色
        Enforcer::addRoleForUser((string)$adminUser->id, 'r_' . $adminUser->role_id);

        // 给管理员分配出库单列表权限
        Enforcer::addPermissionForUser(
            'r_' . $adminUser->role_id,
            (string)$warehouseId,
            'admin.outbound-orders.index',
            'r.admin_rule.password_verify == 1',
            'allow'
        );

        $response = $this->adminSignIn($adminUser)->get(
            route('admin.outbound-orders.index')
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 应当有 ship_to 和 items
        $this->assertArrayHasKey('ship_to', $data);
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);

        // 给管理员分配「启用客户归属」的权限
        Enforcer::addPermissionForUser(
            'r_' . $adminUser->role_id,
            (string)$warehouseId,
            'admin.data-scope.filter-by-user',
            'r.admin_rule.password_verify == 1',
            'allow'
        );

        $response = $this->adminSignIn($adminUser)->get(
            route('admin.outbound-orders.index')
        );
        $response->assertStatus(200);
        $this->assertEquals(0, $response->json('data.total'));

        // 分配客户到管理员，预期能查到订单
        $user->admin_user_id = $adminUser->id;
        $user->save();

        $response = $this->adminSignIn($adminUser)->get(
            route('admin.outbound-orders.index')
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 应当有 ship_to 和 items
        $this->assertArrayHasKey('ship_to', $data);
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);

        // 恢复原始值
        $reflection->setValue($app, $originalValue);
    }



    /**
     * 测试找不到订单
     * @test
     * @group feature/admin
     */
    public function testGetLabelsWhenNoOrderFoundFail()
    {
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => 1])
        )->assertStatus(422)->assertSeeText('\u672a\u627e\u5230\u8ba2\u5355\u8bb0\u5f55');// 未找到订单记录
    }

    /**
     * 测试找不到Label
     * @test
     * @group feature/admin
     */
    public function testGetLabelsWhenNoLabelsFoundFail()
    {
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);

        $response = $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id])
        );
        $response->assertStatus(422)->assertSeeText('no labels found');
    }

    /**
     * 测试找不到Label
     * @test
     * @group feature/admin
     */
    public function testGetLabelsWhenQueueSuccess()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' =>  OutboundOrder::TYPE_BILL_TO_THIRD,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
        ]);

        $testResponse = $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id])
        );
        $testResponse->assertStatus(200);
        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderGetLabels::class);

        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderGetLabels::TYPE . $bulkOutboundOrder->label_image_url);
        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $taskCount = $baskendTaskQuery->count();
        $task = $baskendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);

        //测试强制重试
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id, 'retry' => $task->id])
        )->assertStatus(200);

        $baskendTaskQuery = BackendTask::query();
        $oldTask = $baskendTaskQuery->find($task->id);

        $this->assertNull($oldTask);
    }


    /**
     * 测试异步导入中的订单（表字段为导入中），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing
     */
    public function testIndexWhenAsyncImportingFiltered()
    {
        // 保证 redis 缓存是干净的
        Redis::del(OutboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY);
        // 创建一个出库单
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 这个时候查询是应该有这一条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 设置出库单的导入状态为导入中
        $outboundOrder->import_status = ExcelReader::$importStatusIng;
        $outboundOrder->save();

        // 查询入库单应该是不存在该条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);
    }

    /**
     * 测试异步导入中的订单（RedisKEY List 存在这个出库单 ID），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing
     */
    public function testIndexWhenAsyncImportingRedisFiltered()
    {
        // 创建一个出库单
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 这个时候查询是应该有这一条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 加上导入中 缓存的 ids 集合
        $redis = Redis::connection();
        $redis->lpush($outboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, $outboundOrder->id);

        // 获取列表应该不存在该条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);

        // 移除缓存 应该是 1
        $redis->lrem($outboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, 0, $outboundOrder->id);

        // 获取列表应该不存在该条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);
    }
}
