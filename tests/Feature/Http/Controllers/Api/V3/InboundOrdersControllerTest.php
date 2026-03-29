<?php

namespace Tests\Feature\Http\Controllers\Api\V3;

use App\Commodity;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\PackingMaterial;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Support\Facades\Http;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class InboundOrdersControllerTest extends FeatureTestCase
{
    protected string $testPDFBase64;
    protected string $testJPGBase64;
   public function setUp(): void
    {
        parent::setUp();
        $this->user->api_token = str_random(10);
        $this->user->erp_names = UsersERPNamesSeeder::userERPList('testing')['80000'];
        $this->user->save();
        $this->testPDFBase64 = base64_encode(file_get_contents(base_path('tests/old/files/test.pdf')));
        $this->testJPGBase64 = base64_encode(file_get_contents(base_path('tests/old/files/test.png')));

        // 对这个方法 注入 Helper.php -> uploadOss() 默认返回 https://pdf/test.pdf
        $this->mock(Helper::class, function ($mock) {
            $mock->shouldReceive('uploadOss')
                ->andReturn('https://pdf/test.pdf');
        });
    }

    /**
     * @group v31
     * test: 测试入库单打印接口
     */
    public function testPrint()
    {
        $inboundOrder = factory(InboundOrder::class)->create(['warehouse_id' => 1, 'user_id' => 80000, 'is_official_shipper' => false, 'entry_type' => 'partly', 'trackingNumber' => 'TRK80000']);
        $commodity = factory(Commodity::class)->create(['user_id' => 80000]);
        $box = InboundOrderBox::query()->create([
            'order_id' => $inboundOrder->id,
            'entry_id' => $inboundOrder->id,
            'boxId' => 1,
            'width' => 10,
            'height' => 10,
            'length' => 10,
            'weight' => 10,
        ]);
        InboundOrderBoxItem::query()->create([
            'box_id' => $box->id,
            'entry_id' => $inboundOrder->id,
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);

        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'http://localhost:4000/generated.pdf'], 200)
        ]);

       $response = $this->withHeaders([
           'Authorization' => 'Bearer ' . $this->user->api_token
       ])->get(route('api.v3.inbound-orders.print', [
           'entryId' => $inboundOrder->entryId,
           'type' => '100*100',
           'erpName' => 'Other'
       ]));

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'url' => 'http://localhost:4000/generated.pdf',
                ],
            ]);
    }
}
// @codingStandardsIgnoreEnd
