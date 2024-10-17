<?php

namespace Http\Controllers\Admin\BulkOutboundOrdersControllerTest;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\Commodity;
use App\OrderAddress;
use App\PackingMaterial;
use App\Services\ExcelWriter\BulkOutboundOrderWriter;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ExportPriceTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 1000,
                'credit' => 1000,
                'wallets' => [],
            ]);
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '运费',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '签收费',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '处理费',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '包材费',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '服务费',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '燃油费',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '偏远地址附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => '超长附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => '超重附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => '超大件附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => '旺季附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_CALSUR',
                    'chinese_name' => '加州地区附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_CATEGORY',
                    'chinese_name' => '品类费',
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => '换标费',
                ],
                [
                    'key' => 'CHARGE_NAME_PICKUP_SELF',
                    'chinese_name' => '自提费',
                ],
            ]);
        });
    }

    /**
     * @test
     * @group unit-http-admin-bulk-outbound-order-export-price
     * @return void
     */
    public function testExportPrice()
    {
        $commodity1 = factory(BulkCommodity::class)->create([
           'user_id' => 80000,
        ]);
        $commodity2 = factory(BulkCommodity::class)->create([
           'user_id' => 80000,
        ]);
        // 整理一下数据
        $order = factory(BulkOutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => 'transfer',
        ]);
        $order->state = BulkOutboundOrder::STATE_FINISHED;
        $order->save();

        $deliveries = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);

        // 订单地址
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $deliveries->id,
            'orderable_type' => BulkOutboundOrderDelivery::class,
        ]);
        $address->postal_code = '10001';
        $address->save();

        $packing = factory(PackingMaterial::class)->create([
            'weight' => 20,
            'length' => 1,
            'width' => 1,
            'height' => 1,
            'charge' => 20,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'weight' => 20,
            'delivery_id' => $deliveries->id,
            'packing_material_id' => $packing->id,
        ]);
        $box->weight = 20;
        $box->save();
        $boxItem1 = factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $box->id,
        ]);

        $packing = factory(PackingMaterial::class)->create([
            'weight' => 30,
            'length' => 1,
            'width' => 1,
            'height' => 1,
            'charge' => 30,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'weight' => 30,
            'delivery_id' => $deliveries->id,
            'packing_material_id' => $packing->id,
        ]);
        $box->weight = 30;
        $box->save();
        $boxItem2 = factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $box->id,
        ]);

        // ---------------------------------------------------

        if (true) {
            // 整理一下数据
            $order2 = factory(BulkOutboundOrder::class)->create([
                'warehouse_id' => 1,
                'order_type' => 'transfer',
            ]);
            $order2->state = BulkOutboundOrder::STATE_FINISHED;
            $order2->save();

            $deliveries2 = factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $order2->id,
            ]);

            // 订单地址
            $address2 = factory(OrderAddress::class)->create([
                'orderable_id' => $deliveries2->id,
                'orderable_type' => BulkOutboundOrderDelivery::class,
            ]);
            $address2->postal_code = '10002';
            $address2->save();

            $packing2 = factory(PackingMaterial::class)->create([
                'weight' => 20,
                'length' => 1,
                'width' => 1,
                'height' => 1,
                'charge' => 20,
            ]);
            $box2 = factory(BulkOutboundOrderDeliveryBox::class)->create([
                'weight' => 20,
                'delivery_id' => $deliveries2->id,
                'packing_material_id' => $packing2->id,
            ]);
            $box2->weight = 20;
            $box2->save();

            $packing2 = factory(PackingMaterial::class)->create([
                'weight' => 30,
                'length' => 1,
                'width' => 1,
                'height' => 1,
                'charge' => 30,
            ]);
            $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
                'weight' => 30,
                'delivery_id' => $deliveries2->id,
                'packing_material_id' => $packing2->id,
            ]);
            $box2->weight = 30;
            $box2->save();
        }

        $orders = BulkOutboundOrder::query()->whereIn('id', [$order->id, $order2->id])->orderByDesc('id')->get();

        // 准备导出数据
        $export = new BulkOutboundOrderWriter($orders, '大宗订单列表.csv');
        $header = $export->toHeaderArray();
        $headerCount = count($header);
        $this->assertArrayHasKey('计费重量', array_flip($header));
        $this->assertArrayHasKey('费用总金额', array_flip($header));
        $this->assertArrayHasKey('运费', array_flip($header));
        $this->assertArrayHasKey('处理费', array_flip($header));
        $this->assertArrayHasKey('超长附加费', array_flip($header));
        $this->assertArrayHasKey('旺季附加费', array_flip($header));
        $this->assertArrayHasKey('超大件附加费', array_flip($header));
        $this->assertArrayHasKey('偏远地址附加费', array_flip($header));
        $this->assertArrayHasKey('包材费', array_flip($header));
        $this->assertArrayHasKey('超重附加费', array_flip($header));

        $data = $export->toDataArray()[0];
        $dataCount = count($data);
        $this->assertEquals($headerCount, $dataCount);

        // 整理下数据开始验证
        $resultData = array_combine($header, $data);
        $this->assertEquals(10002, $resultData['收件邮编']);
        $this->assertEquals(0, $resultData['费用总金额']);
        $this->assertEquals(0, $resultData['运费']);
        $this->assertEquals(0, $resultData['处理费']);
        $this->assertEquals(0, $resultData['包材费']);
        $this->assertEquals(0, $resultData['品类费']);
        $this->assertEquals(0, $resultData['换标费']);
        $this->assertEquals(0, $resultData['超长附加费']);
        $this->assertEquals(0, $resultData['超重附加费']);
        $this->assertEquals(0, $resultData['超大件附加费']);
        $this->assertEquals(0, $resultData['偏远地址附加费']);
        $this->assertEquals(0, $resultData['旺季附加费']);
        $this->assertEquals(0, $resultData['自提费']);
    }
}
