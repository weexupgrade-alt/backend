<?php

namespace Tests\Unit\Jobs\Tiktok;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Jobs\Tiktok\BulkOrderCheckStatus;
use App\Models\Tiktok\ThirdPartyShopCommodityMap;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\FeatureTestCase;
use Tests\Traits\TiktokUtil;

class BulkOrderCheckStatusTest extends FeatureTestCase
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
     * 测试推送三方上传检查状态
     */
    public function testTiktokBulkOrderCheckStatusSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG,
            'status' => 'PAID'
        ]);
        $map = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_SELLER,
                    'split_or_combine_tag' => '',
                    'packages' => $tkOrder->packages,
                    'status' => $tkOrder->status,
                ])
            ]]]), 200)
        ]) ;
        $job = new BulkOrderCheckStatus($order, BulkOutboundOrder::STATE_WAITING_FOR_SORT, BulkOutboundOrder::STATE_SORTING);
        $job->handle();
        $this->assertFalse($tkOrder->refresh()->trashed());
        $this->assertFalse($order->refresh()->trashed());
        $this->assertFalse($map->refresh()->trashed());
    }

    /**
     * @group Tiktok
     * 测试推送三方上传检查状态 - package 改变
     */
    public function testTiktokBulkOrderCheckStatusFail()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG,
            'status' => 'PAID'
        ]);
        $map = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_SELLER,
                    'status' => $tkOrder->status,
                    'split_or_combine_tag' => '',
                ])
            ]]]), 200)
        ]) ;
        $job = new BulkOrderCheckStatus($order, BulkOutboundOrder::STATE_WAITING_FOR_SORT, BulkOutboundOrder::STATE_SORTING);
        $job->handle();
        $this->assertTrue($tkOrder->refresh()->trashed());
        $this->assertTrue($order->refresh()->trashed());
        $this->assertTrue($map->refresh()->trashed());
    }

    /**
     * @group Tiktok
     * 测试推送三方上传合单检查状态
     */
    public function testTiktokCombineBulkOrderCheckStatusSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::COMBINE_TAG,
            'status' => 'PAID',
        ]);
        $map = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_SELLER,
                    'split_or_combine_tag' => 'combined',
                    'packages' => $tkOrder->packages,
                    'status' => $tkOrder->status,
                ]),
            ]]]), 200)
        ]) ;
        $job = new BulkOrderCheckStatus($order, BulkOutboundOrder::STATE_WAITING_FOR_SORT, BulkOutboundOrder::STATE_SORTING);
        $job->handle();
        $this->assertFalse($tkOrder->refresh()->trashed());
        $this->assertFalse($order->refresh()->trashed());
        $this->assertFalse($map->refresh()->trashed());
    }

    /**
     * @group Tiktok
     * 测试推送三方上传检查状态 - package 改变
     */
    public function testTiktokCombinedBulkOrderCheckStatusFail()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::COMBINE_TAG,
            'status' => 'PAID'
        ]);
        $map = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_SELLER,
                    'status' => $tkOrder->status,
                    'split_or_combine_tag' => 'combined',
                ])
            ]]]), 200)
        ]) ;
        $job = new BulkOrderCheckStatus($order, BulkOutboundOrder::STATE_WAITING_FOR_SORT, BulkOutboundOrder::STATE_SORTING);
        $job->handle();
        $this->assertFalse($tkOrder->refresh()->trashed());
        $this->assertTrue($order->refresh()->trashed());
        $this->assertTrue($map->refresh()->trashed());
    }
}
