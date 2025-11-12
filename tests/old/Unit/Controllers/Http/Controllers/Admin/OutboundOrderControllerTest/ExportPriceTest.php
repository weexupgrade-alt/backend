<?php

namespace Http\Controllers\Admin\OutboundOrderControllerTest;

use App\OrderAddress;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Outbound\OutboundOrderWriter;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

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
                ]
            ]);
        });
    }

    /**
     * @test
     * @group unit-http-admin-outbound-controller-export-price
     * @return void
     */
    public function testExportPrice()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $order->shipping_channel_key = 'ZIPTO_HD_LTL';
        $address->postal_code = '10001';
        $order->user_id = 80000;
        $order->actual_weight = 1360;
        $order->warehouse_id = 1;
        $order->currency = 'USD';
        $order->state = 'finished';
        $order->remark = '这里是备注';
        $order->charged_meta = [
            'weight' => 200,
        ];
        $order->save();
        $address->save();

        $orders = OutboundOrder::query()->where('id', $order->id)->get();
        // 准备进行导出
        $export = new OutboundOrderWriter($orders, '订单列表.csv', false);
        // 看下新增的几个列是否存在
        $header = $export->toHeaderArray();
        $headerCount = count($header);
        $this->assertArrayHasKey('计费重量', array_flip($header));
        $this->assertArrayHasKey('费用总金额', array_flip($header));
        $this->assertArrayHasKey('运费', array_flip($header));
        $this->assertArrayHasKey('签收费', array_flip($header));
        $this->assertArrayHasKey('处理费', array_flip($header));
        $this->assertArrayHasKey('超长附加费', array_flip($header));
        $this->assertArrayHasKey('旺季附加费', array_flip($header));
        $this->assertArrayHasKey('超大件附加费', array_flip($header));
        $this->assertArrayHasKey('偏远地址附加费', array_flip($header));
        $this->assertArrayHasKey('包材费', array_flip($header));
        $this->assertArrayHasKey('超重附加费', array_flip($header));
        $this->assertArrayHasKey('运费附加费', array_flip($header));
        $this->assertArrayHasKey('住宅地址附加费', array_flip($header));
        $this->assertArrayHasKey('服务费', array_flip($header));
        $this->assertArrayHasKey('燃油费', array_flip($header));
        $this->assertArrayHasKey('加州地区附加费', array_flip($header));
        // 查看下具体数据
        $data = $export->toDataArray();
        $dataCount = count($data[0]);

        $this->assertEquals($headerCount, $dataCount);

        // 整理下数据开始验证
        $resultData = array_combine($header, $data[0]);
        $this->assertEquals(200, $resultData['计费重量']);
        $this->assertEquals(0, $resultData['费用总金额']);
        $this->assertEquals(0, $resultData['运费']);
        $this->assertEquals(0, $resultData['处理费']);
        $this->assertEquals(0, $resultData['超长附加费']);
        $this->assertEquals(0, $resultData['旺季附加费']);
        $this->assertEquals(0, $resultData['超大件附加费']);
        $this->assertEquals(0, $resultData['偏远地址附加费']);
        $this->assertEquals(0, $resultData['包材费']);
        $this->assertEquals(0, $resultData['超重附加费']);
        $this->assertEquals(0, $resultData['运费附加费']);
        $this->assertEquals(0, $resultData['住宅地址附加费']);
        $this->assertEquals(0, $resultData['服务费']);
        $this->assertEquals(0, $resultData['燃油费']);
        $this->assertEquals(0, $resultData['加州地区附加费']);
    }
}
