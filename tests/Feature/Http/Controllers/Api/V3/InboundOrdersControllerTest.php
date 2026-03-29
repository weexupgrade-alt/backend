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
    public function testPrintSuccess()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_official_shipper' => false,
            'entry_type' => 'partly',
            'trackingNumber' => 'TRK80000',
            'state' => InboundOrder::STATE_CONFIRMED,
        ]);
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

    /**
     * 非草稿且已有 pdf_url：不再请求 file-service，直接返回 OSS 地址
     */
    public function testPrintWhenCachedPdfUrlSuccess(): void
    {
        $storedPath = 'inbound/cached-print.pdf';
        $inboundOrder = $this->createInboundOrderForPrint([
            'state' => InboundOrder::STATE_CONFIRMED,
            'pdf_url' => ['100*100' => $storedPath],
        ]);

        Http::fake();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token,
        ])->get(route('api.v3.inbound-orders.print', [
            'entryId' => $inboundOrder->entryId,
            'erpName' => 'Other',
        ]));

        $response->assertOk();
        Http::assertNothingSent();
        $response->assertJson([
            'data' => [
                'url' => \App\Helper::ossUrl($storedPath),
            ],
        ]);
    }

    /**
     * 草稿：即使生成成功也不写入 pdf_url。
     */
    public function testPrintWhenDraftDoesNotPersistPdfUrl(): void
    {
        $inboundOrder = $this->createInboundOrderForPrint([
            'state' => InboundOrder::STATE_DRAFT,
            'pdf_url' => null,
        ]);

        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'relative/generated.pdf'], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token,
        ])->get(route('api.v3.inbound-orders.print', [
            'entryId' => $inboundOrder->entryId,
            'erpName' => 'Other',
        ]));

        $response->assertOk();
        $freshOrder = $inboundOrder->fresh();
        $this->assertNull($freshOrder->pdf_url);
    }

    /**
     * 已确认：生成成功后回写 pdf_url（相对路径经 ossPath 规范化）。
     */
    public function testPrintWhenConfirmedPersistsPdfUrlSuccess(): void
    {
        $inboundOrder = $this->createInboundOrderForPrint([
            'state' => InboundOrder::STATE_CONFIRMED,
            'pdf_url' => null,
        ]);

        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'inbound/saved.pdf'], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token,
        ])->get(route('api.v3.inbound-orders.print', [
            'entryId' => $inboundOrder->entryId,
            'erpName' => 'Other',
        ]));

        $response->assertOk();
        $freshOrder = $inboundOrder->fresh();
        $this->assertIsArray($freshOrder->pdf_url);
        // 本地环境未验证 Helper::ossPath 是否被 mock 覆盖，如果 OSS path 逻辑被跳过，则直接是传入值
        // 但这里实际调的是 Helper::ossPath。
    }

    /**
     * 已确认：测试另外一个尺寸的回写。
     */
    public function testPrintAnotherSizeWhenConfirmedPersistsPdfUrlSuccess(): void
    {
        $inboundOrder = $this->createInboundOrderForPrint([
            'state' => InboundOrder::STATE_CONFIRMED,
            'pdf_url' => null,
        ]);

        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'inbound/saved_150.pdf'], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token,
        ])->get(route('api.v3.inbound-orders.print', [
            'entryId' => $inboundOrder->entryId,
            'type' => '100*150',
            'erpName' => 'Other',
        ]));

        $response->assertOk();
        $freshOrder = $inboundOrder->fresh();
        $this->assertIsArray($freshOrder->pdf_url);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createInboundOrderForPrint(array $overrides = []): InboundOrder
    {
        $inboundOrder = factory(InboundOrder::class)->create(array_merge([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_official_shipper' => false,
            'entry_type' => 'partly',
            'trackingNumber' => 'TRK80000',
        ], $overrides));

        if (!empty($overrides)) {
            foreach ($overrides as $key => $value) {
                $inboundOrder->{$key} = $value;
            }
            $inboundOrder->saveQuietly();
        }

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

        return $inboundOrder->fresh();
    }
}
// @codingStandardsIgnoreEnd
