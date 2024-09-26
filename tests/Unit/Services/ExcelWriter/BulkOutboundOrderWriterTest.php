<?php

namespace Tests\Unit\Services\ExcelWriter;

use App\AdminUser;
use App\BackendTask;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\OrderAddress;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class BulkOutboundOrderWriterTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试 Host端大宗订单的excel导出功能是否正常
     * @test
     * @group Unit/Services/ExcelWriter
     * @group ExcelExport1
     * @return void
     */
    public function testItHostCanWriteExcelForBulkOutboundOrder(): void
    {
        // mock user_panel 的pushUser方法
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('pushUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $adminUser = AdminUser::query()->first();
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        $token = auth('admin')->login($adminUser);

        // 创建测试数据
        /** @var BulkOutboundOrder $bulkOutboundOrder */
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'orderId' => '123456789',
            'created_at' => Carbon::now()->subDays(),
            'warehouse_id' => $adminUser->default_warehouse,
        ]);

        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
            'meta' => ['ups_label' => true]
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $bulkOutboundOrder->user_id,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
            'commodity_id' => $bulkCommodity->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOutboundOrderDelivery->id,
            'orderable_type' => BulkOutboundOrderDelivery::class,
        ]);

        // 默认导出
        $response = $this->get('/admin/bulk-outbound-orders?exportExcel=true&token=' . $token . '&language=zh_CN');
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
//        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

//         判断导出的文件内容是否符合预期
//        $response->assertSee('订单号,订单类型,参考号1,参考号2,跟踪号,SKU,条码,计费重量,状态,是否删除,仓库,收件邮编,创建时间,费用总金额,运费,处理费,包材费,品类费,换标费,超长附加费,超重附加费,超大件附加费,偏远地址附加费,旺季附加费,自提费');

//        $seeData = [
//            $bulkOutboundOrder->orderId,
//            $bulkOutboundOrder->type,
//            $bulkOutboundOrder->getDeliveryAttributesBy('reference_1'),
//            $bulkOutboundOrder->getDeliveryAttributesBy('reference_2'),
//            $bulkOutboundOrder->cached_trackings ?? '',
//            $bulkOutboundOrder->getCachedSkus(false, 2, true),
//            $bulkOutboundOrder->state,
//            $bulkOutboundOrder->deleted_at ? '是' : '否',
//            $bulkOutboundOrder->warehouse->code,
//            $bulkOutboundOrder->created_at,
//        ];

//        foreach ($seeData as $see) {
//            $response->assertSeeText($see);
//        }
    }

    /**
     * 测试 Host端大宗订单的excel导出功能是否正常
     * @test
     * @group Unit/Services/ExcelWriter
     * @group ExcelExport1
     * @return void
     */
    public function testItHostCanWriteExcelForBulkOutboundOrder2(): void
    {
        // mock user_panel 的pushUser方法
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('pushUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $adminUser = AdminUser::query()->first();
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        $token = auth('admin')->login($adminUser);

        // 创建测试数据
        /** @var BulkOutboundOrder $bulkOutboundOrder */
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'orderId' => '123456789',
            'created_at' => Carbon::now()->subDays(),
            'warehouse_id' => $adminUser->default_warehouse,
        ]);

        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
            'meta' => ['ups_label' => true]
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $bulkOutboundOrder->user_id,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
            'commodity_id' => $bulkCommodity->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOutboundOrderDelivery->id,
            'orderable_type' => BulkOutboundOrderDelivery::class,
        ]);

        $seeData = [
            $bulkOutboundOrder->orderId,
            $bulkOutboundOrder->order_type,
            $bulkOutboundOrder->getDeliveryAttributesBy('reference_1'),
            $bulkOutboundOrder->getDeliveryAttributesBy('reference_2'),
            $bulkOutboundOrder->cached_trackings ?? '',
            $bulkOutboundOrder->getCachedSkus(false, 2, true),
            $bulkOutboundOrder->state,
            $bulkOutboundOrder->deleted_at ? '是' : '否',
            $bulkOutboundOrder->warehouse->code,
            $bulkOutboundOrder->created_at,
        ];
        // 附带条件导出
        $response = $this->get('/admin/bulk-outbound-orders?exportExcel=true&token=' .
            $token . '&queryUserId=' . $bulkOutboundOrder['user_id']);
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }
}
