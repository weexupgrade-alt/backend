<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\InventoryLog;
use App\Jobs\Temu\WarehouseInventoryChangePush;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\ShippingOrder;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class WarehouseInventoryChangePushTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;

    private $user;
    private $commodity;
    private $temuMap;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $user = User::find($temuMap->user_id);
        $user->email_verify = true;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        $sku = array_get($temuMap->skus, 0);
        $this->commodity = Commodity::where('SKU', $sku)->first();
    }

    /**
     * @group Temu
     * 测试更仓库库存变动推送 - 成功
     */
    public function testInventoryChangePushSuccess()
    {
        Queue::fake();
        WarehouseInventoryLog::create([
            'storage_area' => Warehouse::AREA_RACK,
            'changeMethod' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'beforeQuantity' => 0,
            'afterQuantity' => 1,
            'addQuantity' => 1,
            'deduceQuantity' => 0,
            'containerId' => 1,
            'commodityId' => $this->commodity->id,
            'remark' => '',
            'total_quantity' => 1,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'container_type' => 'all',
        ]);
        Queue::assertPushedOn('temu:warehouse-inventory-change', WarehouseInventoryChangePush::class);
    }
    /**
     * @group Temu
     * 测试商品信息推送 - 成功
     */
    public function testWarehouseInventoryChangePushSuccess()
    {
        $log = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $this->commodity->id,
            'user_id' => $this->user->id,
            'change_method' => WarehouseInventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
        ]);
        $instance = new FakeWarehouseInventoryChangePush($log);
        $instance->setTestFunc(function ($request, $logAppend, $pushType) {
            $this->assertEquals(config('temu.common_uri.warehouse-inventory-change-push'), $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('cwCustomCode', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('cwSkuCode', $request);
            $this->assertArrayHasKey('cwWarehouseCode', $request);
            $this->assertArrayHasKey('startQty', $request);
            $this->assertArrayHasKey('endQty', $request);
            $this->assertArrayHasKey('changeQty', $request);
            $this->assertArrayHasKey('optType', $request);
            $this->assertArrayHasKey('platformOpt', $request);
            $this->assertArrayHasKey('refNo', $request);
            $this->assertArrayHasKey('remark', $request);
            $this->assertArrayHasKey('changeTime', $request);
            // 公共参数
            $this->assertArrayHasKey('type', $request);
            $this->assertArrayHasKey('client_id', $request);
            $this->assertArrayHasKey('target_client_id', $request);
            $this->assertArrayHasKey('timestamp', $request);
            $this->assertArrayHasKey('data_type', $request);
            $this->assertArrayHasKey('sign', $request);
        });
        $instance->handle();
    }

    /**
     * @group Temu
     * 测试temu出库单仓库库存变动130推送 - 成功
     */
    public function testTemuOrderWarehouseInventoryChangePushSuccess()
    {
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id, 'order_type' => ShippingOrder::TYPE_OUTBOUND_ORDER]);
        $outboundOrder->save();
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $log = factory(WarehouseInventoryLog::class)->create([
            'commodity_id'  => $this->commodity->id,
            'user_id'       => $this->user->id,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'order_type'    => ShippingOrder::TYPE_OUTBOUND_ORDER,
            'order_id'      => $outboundOrder->id,
        ]);
        $instance = new FakeWarehouseInventoryChangePush($log);
        $instance->setTestFunc(function ($request, $logAppend, $pushType) use ($batchOrderList) {
            $this->assertEquals(config('temu.common_uri.warehouse-inventory-change-push'), $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('cwCustomCode', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('cwSkuCode', $request);
            $this->assertArrayHasKey('cwWarehouseCode', $request);
            $this->assertArrayHasKey('startQty', $request);
            $this->assertArrayHasKey('endQty', $request);
            $this->assertArrayHasKey('changeQty', $request);
            $this->assertArrayHasKey('optType', $request);
            $this->assertArrayHasKey('platformOpt', $request);
            $this->assertArrayHasKey('refNo', $request);
            $this->assertArrayHasKey('remark', $request);
            $this->assertArrayHasKey('changeTime', $request);
            // 公共参数
            $this->assertArrayHasKey('type', $request);
            $this->assertArrayHasKey('client_id', $request);
            $this->assertArrayHasKey('target_client_id', $request);
            $this->assertArrayHasKey('timestamp', $request);
            $this->assertArrayHasKey('data_type', $request);
            $this->assertArrayHasKey('sign', $request);
            $this->assertEquals($batchOrderList->batch_order_no, $request['refNo']);
        });
        $instance->handle();
    }
}
// @codingStandardsIgnoreStart
class FakeWarehouseInventoryChangePush extends WarehouseInventoryChangePush
{
    private $testFunc;
    /**
     * 重写sendRequest方法，校验传参
     */
    public function sendRequest(array $request, array $logAppend, string $pushType): ?array
    {
        if(is_callable($this->testFunc)) {
            return call_user_func($this->testFunc, $request, $logAppend, $pushType);
        }
    }
    public function setTestFunc($func)
    {
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd
