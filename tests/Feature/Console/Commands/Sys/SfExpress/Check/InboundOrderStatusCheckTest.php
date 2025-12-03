<?php

namespace Tests\Feature\Console\Commands\Sys\SfExpress\Check;

use App\InboundOrder;
use App\Models\SfExpress\SfInboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class InboundOrderStatusCheckTest extends FeatureTestCase
{
    /**
     * 构造一个最小可用的 SfInboundOrder 记录
     */
    private function makeSfOrder(int $inboundOrderId, array $overrides = []): SfInboundOrder
    {
        // 先创建基础数据（不覆盖 state，模型默认初始态为 draft）
        $base = [
            'transaction_id'         => SfTools::makeUniqueTransactionId(),
            'company_code'           => 'ZMT',
            'warehouse_code'         => 'ZIPTO_IL1',
            'sf_user_id'             => 1,
            'vendor_code'            => 'ZMT',
            'user_id'                => 80000,
            'monthly_account'        => '',
            'erp_order'              => $this->faker->uuid,
            'erp_order_type'         => '2103',
            'receipt_id'             => $this->faker->uuid,
            'sf_order_type'          => '10',
            'order_date'             => Carbon::now()->toDateTimeString(),
            'buyer'                  => '',
            'buyer_phone'            => '',
            'transport_type'         => 1,
            'scheduled_receipt_date' => Carbon::now()->toDateTimeString(),
            'details'                => [
                'detail' => [
                    'erp_order_line_num' => '1',
                    'sku_no'             => $SKU ?? $this->faker->uuid,
                    'qty'                => '1.00000',
                    'qty_um'             => 'EA',
                    'price'              => '0.00000',
                    'inventory_status'   => '10',
                ],
            ],
        ];;

        // 从 overrides 取出特殊字段
        $updatedAt = $overrides['updated_at'] ?? now()->subSeconds(300);
        $state = $overrides['state'] ?? SfInboundOrder::STATE_ACCEPTED;
        unset($overrides['updated_at'], $overrides['state']);

        /** @var SfInboundOrder $sf */
        $sf = SfInboundOrder::query()->create(array_replace($base, $overrides));
        if ($inboundOrderId){
            $sf->inbound_order_id = $inboundOrderId;
        }
        // 创建后再单独设置状态与更新时间，避免被状态机初始化覆盖
        $sf->state = $state;
        $sf->updated_at = $updatedAt;
        $sf->save();

        return $sf;
    }

    /**
     * @test 没有查找到系统订单
     */
    public function testHandleWhenNotOrder(): void
    {
        // 创建一个 SF 订单，指向不存在的系统订单
        $sf = $this->makeSfOrder(123456789, [
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:inbound-order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("SF订单表：sf_inbound_orders，对应id：{$sf->id}，关联的至美通系统订单id：123456789，在系统内不存在", $output);
    }

    /**
     * @test SF订单表：sf_inbound_orders，对应id：{$sfOrder->id}，状态为：{$sfOrder->state}，此状态不存在于状态列表内
     */
    public function testHandleWhenNotInStateList(): void
    {
        $sf = $this->makeSfOrder(987654321, [
            'state'      => 'zpc',
            'updated_at' => now()->subSeconds(300),
        ]);
        ob_start();
        Artisan::call('sys:sf:check:inbound-order-status-check');
        $output = ob_get_clean();
        $this->assertStringContainsString("SF订单表：sf_inbound_orders，对应id：{$sf->id}，状态为：{$sf->state}，此状态不存在于状态列表内", $output);
    }

    /**
     * 一定时间内更新的数据，队列可能尚未完成，不进行判断（SF 或 系统订单任一处于保护期都跳过）所以没有异常信息
     */
    public function testHandleWhenInGapTime(): void
    {
        // 新建一个至美通入库单
        $inboundOrder = factory(InboundOrder::class)->create(
            [
                'user_id' => '80000'
            ]
        );
        $this->makeSfOrder($inboundOrder->id, [
            'updated_at' => now()->subSeconds(300),
            'state'      => SfInboundOrder::STATE_ACCEPTED,
        ]);
        ob_start();
        Artisan::call('sys:sf:check:inbound-order-status-check');
        $output = ob_get_clean();
        $this->assertEmpty($output);
    }

    /**
     * @test 已删除但未取消状态不一致
     */
    public function testHandleWhenDeletedButNotCanceled(): void
    {
        // 创建一个系统订单并软删除
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => '80000',
            'updated_at' => now()->subSeconds(300),
        ]);

        // 创建一个SF订单，状态不是已取消，但已被软删除
        $sfOrder = $this->makeSfOrder($inboundOrder->id, [
            'state'      => SfInboundOrder::STATE_CANCELLED,
        ]);
        $sfOrder->delete();
        $sfOrder->updated_at = now()->subSeconds(300);
        $sfOrder->save();
        ob_start();
        Artisan::call('sys:sf:check:inbound-order-status-check');
        $output = ob_get_clean();
        $this->assertStringContainsString(
            "SF订单表：sf_inbound_orders，对应id：{$sfOrder->id}，状态为已取消，但关联的至美通系统订单id：{$inboundOrder->id}，两者删除状态不一致",
            $output
        );
    }

    /**
     * SF单完成上架 ， 至美通单不是上架状态
     */
    public function testHandleWhenSfCompletedButNotInShelf(): void
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => '80000',
            'updated_at' => now()->subSeconds(300),
        ]);

        $sfOrder = $this->makeSfOrder($inboundOrder->id, [
            'state'      => SfInboundOrder::STATE_ON_SHELVES,
        ]);
        $sfOrder->updated_at = now()->subSeconds(300);
        $sfOrder->save();
        ob_start();
        Artisan::call('sys:sf:check:inbound-order-status-check');
        $output = ob_get_clean();
        $this->assertStringContainsString(
            "SF订单表：sf_inbound_orders，对应id：{$sfOrder->id}，状态为{$sfOrder->state}，但关联的至美通系统订单id：{$inboundOrder->id}，状态为：{$inboundOrder->state}，两者状态不一致",
            $output
        );
    }

    /**
     * 判断接单状态
     */
    public function testHandleWhenInAccepted(): void
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => '80000',
        ]);
        $inboundOrder->state = InboundOrder::STATE_ON_SHELVES;
        $inboundOrder->updated_at = now()->subSeconds(300);
        $inboundOrder->save();

        $sfOrder = $this->makeSfOrder($inboundOrder->id, [
            'state'      => SfInboundOrder::STATE_ACCEPTED,
        ]);
        $sfOrder->updated_at = now()->subSeconds(300);
        $sfOrder->save();

        ob_start();
        Artisan::call('sys:sf:check:inbound-order-status-check');
        $output = ob_get_clean();
        $this->assertStringContainsString(
            "SF订单表：sf_inbound_orders，对应id：{$sfOrder->id}，状态为{$sfOrder->state}，但关联的至美通系统订单id：{$inboundOrder->id}，状态为：{$inboundOrder->state}，两者状态不一致",
            $output
        );

    }
}
// @codingStandardsIgnoreEnd

