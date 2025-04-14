<?php

namespace Tests\Unit\Jobs\Tiktok;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Jobs\Tiktok\BulkOrderCancelStatus;
use App\Models\Tiktok\ThirdPartyShopCommodityMap;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use Tests\Traits\TiktokUtil;

class BulkOrderCancelStatusTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;
    use TiktokUtil;

    private $userId;
    private $commodity;
    private $userConfig;
    private $shopInfo;
    private $tkWarehouseId;
    private $warehouse;
    private $skuMap;
    private $mock;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $this->userConfig = factory(TkPullOrderUserConfig::class)->create();
        $this->shopInfo = $this->userConfig->thirdPartyShopInfo;
        $this->userId = $this->userConfig->user_id;
        $this->tkWarehouseId = $this->faker->randomNumber(9, true);
        $this->warehouse = Warehouse::first();
        $this->shopInfo->tk_warehouse_map = [$this->tkWarehouseId => $this->warehouse->code];
        $this->shopInfo->save();
        $this->commodity = factory(Commodity::class)->create([
            'user_id' => $this->userConfig->user_id,
            'height' => 10,
            'width' => 10,
            'length' => 10,
            'weight' => 10,
        ]);
        $this->skuMap = factory(ThirdPartyShopCommodityMap::class)->create([
            'user_id'                  => $this->userConfig->user_id,
            'third_party_shop_info_id' => $this->shopInfo->id,
            'local_sku_id'             => $this->commodity->id,
            'local_seller_sku'         => $this->commodity->SKU
        ]);
    }

    /**
     * @group Tiktok
     * 测试推送三方面单请求取消
     */
    public function testTiktokOrderRequestCancelSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 关联 TK 单
        $tkOrder1 = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::COMBINE_TAG,
            'state' => TkOriginalOrder::STATE_ADMIN_DELETE,
        ]);
        $tkOrder2 = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::COMBINE_TAG ,
            'packages' => $tkOrder1->packages,
            'state' => TkOriginalOrder::STATE_ADMIN_DELETE,
        ]);
        $map1 = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder1->id,
            'tk_order_id'          => $tkOrder1->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        $map2 = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder2->id,
            'tk_order_id'          => $tkOrder2->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fakeSequence()
            ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                    $this->generateOrder([
                        'id' => $tkOrder1->tk_order_id,
                        'warehouse_id' => $this->tkWarehouseId ,
                        'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_TIKTOK,
                        'status' => 'CANCELLED',
                        'split_or_combine_tag' => 'COMBINED',
                        'cancel_reason' => 'Buyer requested cancellation'
                    ]),
                ]]]))
            ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                    $this->generateOrder([
                        'id' => $tkOrder2->tk_order_id,
                        'warehouse_id' => $this->tkWarehouseId ,
                        'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_TIKTOK,
                        'status' => 'CANCELLED',
                        'split_or_combine_tag' => 'COMBINED',
                        'cancel_reason' => 'Buyer requested cancellation'
                    ])
                ]]]));

        $job1 = new BulkOrderCancelStatus($tkOrder1->thirdPartyShopInfo, $tkOrder1);
        $job1->handle();
        $this->assertTrue($tkOrder1->refresh()->trashed());
        $this->assertTrue($map1->refresh()->trashed());
        $this->assertTrue($order->refresh()->trashed());

        $job2 = new BulkOrderCancelStatus($tkOrder2->thirdPartyShopInfo, $tkOrder2);
        $job2->handle();
        $this->assertTrue($tkOrder2->refresh()->trashed());
        $this->assertTrue($map2->refresh()->trashed());
    }
}
