<?php

namespace Http\Controllers\Admin\DailyOrdersControllerTest;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Support\Facades\DB;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\old\Unit\UnitTestCase;

class IndexTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @group admin-daily-order-controller-index
     * @return void
     */
    public function testIndex()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.daily-orders.index';

        foreach (GeneralParameterValidationParamsTest::validateWarehouseIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'warehouseId' => $value
            ]));
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        // 构造数据 进行一次正常请求
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'is_imported' => false,
        ]);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();

        factory(OrderItem::class)->create([
           'orderable_id' => $order->id,
           'orderable_type' => OutboundOrder::class,
           'commodity_id' => $commodity->id,
           'count' => 2,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
        ]);
        $storage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'maxcount' => 10000,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'commodity_id' => $commodity,
            'container_id' => $storage->container_id,
        ]);

        // 创建状态变更记录
        DB::table('state_machine_logs')->insert([
            'id' => 1,
            'logable_type' => OutboundOrder::class,
            'logable_id' => $order->id,
            'to' => OutboundOrder::STATE_SORTED,
            'from' => OutboundOrder::STATE_SORTED,
            'created_at' => now(),
        ]);

        $response = $this->get(route($baseUrl, [
            'warehouseId' => 1,
        ]));
        $response->assertOk();
    }
}
