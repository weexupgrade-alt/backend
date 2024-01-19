<?php

namespace Tests\Api\V2;

use App\BulkOutboundOrderDeliveryBox;
use App\OutboundOrder;
use App\User;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Queue;
use App\BulkOutboundOrderDeliveryItem;
use Illuminate\Foundation\Testing\WithFaker;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodesTimeout;

class BulkOutboundOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->save();
    }

    public function testStoreWithMaterial()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id
        ]);
        $data = [
            'erp_name' => User::ERP_JHERP,
            'erp_order_id' => '247573862-C2',
            'warehouse_id' => 1,
            'type' => BulkOutboundOrder::SOURCE_WAYFAIR,
            'boxes' => [
                [
                    'tracking_no' => '782987105309',
                    'label_image_url' => 'label-of-pdfs/testurl',
                    'items' => [
                        [
                            'id' => $commodity->id,
                            'count' => 1,
                        ],
                    ]
                ]
            ],
        ];
        // 传递一个错误的包材选项，应该为 422
        $data['boxes'][0]['package_type'] = 'WRONG';
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            "api/v2/bulk-outbound-orders",
            $data
        )->assertStatus(422);

        // 传递正确的包材选项，应该为 200
        $data['boxes'][0]['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            "api/v2/bulk-outbound-orders",
            $data
        )->assertStatus(200);
        $box = BulkOutboundOrderDeliveryBox::latest('id')->first();
        $this->assertEquals($box->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
    }
}
