<?php

namespace Tests\Feature\Console\Commands\Sys\SfExpress\Check;

use App\LockableOrder;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Artisan;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class TransferOrderStatusCheckTest extends FeatureTestCase
{
    use WithFaker;

    /**
     * 构造一个最小可用的 SfTransferOrder 记录
     */
    private function makeSfTransferOrder(int $outboundOrderId, array $overrides = []): SfTransferOrder
    {
        // 先创建基础数据
        $base = [
            'outbound_order_id' => $outboundOrderId,
            'sf_user_id'        => 1,
            'user_id'           => 80000,
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => 'ZMT',
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'shipment_id'       => 'SHP' . $this->faker->unique()->randomNumber(6, true),
            'receiver_company'  => 'ACME LTD',
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ];

        // 从 overrides 取出特殊字段
        $updatedAt = $overrides['updated_at'] ?? now()->subSeconds(300);
        $state = $overrides['state'] ?? SfTransferOrder::STATE_ACCEPTED;
        unset($overrides['updated_at'], $overrides['state']);

        /** @var SfTransferOrder $sf */
        $sf = SfTransferOrder::create(array_replace($base, $overrides));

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
        // 创建一个 SF 中转订单，指向不存在的系统订单
        $sf = $this->makeSfTransferOrder(123456789, [
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF批量中转订单表：sf_transfer_orders，对应id：{$sf->id}，关联的至美通系统订单id：{$sf->outbound_order_id}，在系统内不存在",
            $output
        );
    }

    /**
     * @test 此状态不存在于状态列表内
     */
    public function testHandleWhenNotInStateList(): void
    {
        $sf = $this->makeSfTransferOrder(987654321, [
            'state'      => 'invalid_state',
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF批量中转订单表：sf_transfer_orders，对应id：{$sf->id}，状态为：invalid_state，此状态不存在于状态列表内",
            $output
        );
    }

    /**
     * @test 已经取消但删除状态不一致
     */
    public function testHandleWhenCanceledButNotDelete(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_CANCELLED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF批量中转订单表：sf_transfer_orders，对应id：{$sf->id}，状态为已取消，但关联的至美通系统订单id：{$order->id}，两者删除状态不一致",
            $output
        );
    }

    /**
     * @test 已经取消但SF订单未删除
     */
    public function testHandleWhenCanceledButSfOrderNotDeleted(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_CANCELLED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF批量中转订单表：sf_transfer_orders，对应id：{$sf->id}，状态为已取消，但关联的至美通系统订单id：{$order->id}，两者删除状态不一致",
            $output
        );
    }

    /**
     * @test 发货完成但系统单未完成
     */
    public function testHandleWhenShippedButOutboundNotFinished(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = 'draft';
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_SHIPPED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF批量中转订单表：sf_transfer_orders，对应id：{$sf->id}，状态为{$sf->state}，但关联的至美通系统订单id：{$order->id}，状态为：{$order->state}，两者状态不一致",
            $output
        );
    }

    /**
     * @test 已接单但系统单状态不在允许范围
     */
    public function testHandleWhenAcceptedButOutboundNotInMiddleStates(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = 'draft';
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_ACCEPTED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF批量中转订单表：sf_transfer_orders，对应id：{$sf->id}，状态为{$sf->state}，但关联的至美通系统订单id：{$order->id}，状态为：{$order->state}，两者状态不一致",
            $output
        );
    }

    /**
     * @test SF订单在保护期内跳过检查
     */
    public function testHandleWhenSfOrderInGapTime(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = 'draft';
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        // SF订单在保护期内（120秒内更新）
        $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_ACCEPTED,
            'updated_at' => now()->subSeconds(60),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        // 保护期内应该跳过检查，无错误输出
        $this->assertSame('', $output);
    }

    /**
     * @test 系统订单在保护期内跳过检查
     */
    public function testHandleWhenOutboundOrderInGapTime(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = 'draft';
        // 系统订单在保护期内
        $order->updated_at = now()->subSeconds(60);
        $order->save();

        $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_ACCEPTED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        // 保护期内应该跳过检查，无错误输出
        $this->assertSame('', $output);
    }

    /**
     * @test 成功用例：接单状态系统单在有效中间状态范围内
     */
    public function testHandleSuccessWhenAcceptedWithValidMiddleStates(): void
    {
        // 测试所有有效的中间状态
        $validStates = [
            LockableOrder::STATE_CONFIRMING,
            LockableOrder::STATE_ACCOUNTING_INVENTORY,
            LockableOrder::STATE_WAITING_FOR_SORT,
            ShippingOrder::STATE_WAITING_FOR_SUB_BOX,
            ShippingOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            ShippingOrder::STATE_WAITING_FOR_PACKING_SLIP,
            ShippingOrder::STATE_WAITING_FOR_TRACKING,
            ShippingOrder::STATE_WAITING_FOR_SHIP,
            ShippingOrder::STATE_UNCHARGED,
            ShippingOrder::STATE_CHARGING,
            ShippingOrder::STATE_WAITING_FOR_MEASUREMENT,
        ];

        foreach ($validStates as $validState) {
            $order = factory(OutboundOrder::class)->create();
            $order->state = $validState;
            $order->updated_at = now()->subSeconds(300);
            $order->save();

            $this->makeSfTransferOrder($order->id, [
                'state'      => SfTransferOrder::STATE_ACCEPTED,
                'updated_at' => now()->subSeconds(300),
            ]);
        }

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }

    /**
     * @test 成功用例：已发运状态系统单为已完成
     */
    public function testHandleSuccessWhenShippedWithFinishedOutbound(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = ShippingOrder::STATE_FINISHED;
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_SHIPPED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }

    /**
     * @test 成功用例：已取消状态两边都已删除
     */
    public function testHandleSuccessWhenCanceledAndBothDeleted(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->delete(); // 软删除

        $sf = $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_CANCELLED,
            'updated_at' => now()->subSeconds(300),
        ]);
        $sf->delete(); // 软删除

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }

    /**
     * @test 成功用例：综合测试无任何输出
     */
    public function testHandleSuccess(): void
    {
        // 接单中 + 系统单中间态
        $order1 = factory(OutboundOrder::class)->create();
        $order1->state = LockableOrder::STATE_WAITING_FOR_SORT;
        $order1->updated_at = now()->subSeconds(300);
        $order1->save();
        $this->makeSfTransferOrder($order1->id, [
            'state'      => SfTransferOrder::STATE_ACCEPTED,
            'updated_at' => now()->subSeconds(300),
        ]);

        // 已发运 + 系统单已完成
        $order2 = factory(OutboundOrder::class)->create();
        $order2->state = ShippingOrder::STATE_FINISHED;
        $order2->updated_at = now()->subSeconds(300);
        $order2->save();
        $this->makeSfTransferOrder($order2->id, [
            'state'      => SfTransferOrder::STATE_SHIPPED,
            'updated_at' => now()->subSeconds(300),
        ]);

        // 已取消 + 两边都已删除
        $order3 = factory(OutboundOrder::class)->create();
        $order3->updated_at = now()->subSeconds(300);
        $order3->delete();
        $sf3 = $this->makeSfTransferOrder($order3->id, [
            'state'      => SfTransferOrder::STATE_CANCELLED,
            'updated_at' => now()->subSeconds(300),
        ]);
        $sf3->delete();

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }

    /**
     * @test 草稿状态不进行检查
     */
    public function testHandleWhenDraftState(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = 'draft';
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_DRAFT,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        // 草稿状态不在检查范围内，应该无输出
        $this->assertSame('', $output);
    }

    /**
     * @test SF订单已取消但系统订单已删除、SF订单未删除
     */
    public function testHandleWhenCanceledAndOutboundDeletedButSfNotDeleted(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        // 直接设置 deleted_at 而不是调用 delete()，避免触发模型事件
        $order->deleted_at = now();
        $order->save();

        // SF订单未删除（deleted_at 为 null）
        $sf = $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_CANCELLED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF批量中转订单表：sf_transfer_orders，对应id：{$sf->id}，状态为已取消，但关联的至美通系统订单id：{$order->id}，两者删除状态不一致",
            $output
        );
    }

    /**
     * @test SF订单已取消且已删除，但系统订单未删除
     */
    public function testHandleWhenCanceledAndSfDeletedButOutboundNotDeleted(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->save(); // 系统订单未删除

        $sf = $this->makeSfTransferOrder($order->id, [
            'state'      => SfTransferOrder::STATE_CANCELLED,
            'updated_at' => now()->subSeconds(300),
        ]);
        // 直接设置 deleted_at 而不是调用 delete()，避免触发状态机
        // 禁用 timestamps 防止 updated_at 被自动更新
        $sf->timestamps = false;
        $sf->deleted_at = now();
        $sf->updated_at = now()->subSeconds(300);
        $sf->save();

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        // SF 订单 deleted_at 不为空，系统订单 deleted_at 为空
        // 两者删除状态不一致
        $this->assertStringContainsString(
            "SF批量中转订单表：sf_transfer_orders，对应id：{$sf->id}，状态为已取消，但关联的至美通系统订单id：{$order->id}，两者删除状态不一致",
            $output
        );
    }

    /**
     * @test 多条错误同时输出
     */
    public function testHandleWithMultipleErrors(): void
    {
        // 错误1：系统订单不存在
        $sf1 = $this->makeSfTransferOrder(999999999, [
            'updated_at' => now()->subSeconds(300),
        ]);

        // 错误2：状态不在列表内
        $sf2 = $this->makeSfTransferOrder(888888888, [
            'state'      => 'unknown_state',
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("对应id：{$sf1->id}", $output);
        $this->assertStringContainsString("对应id：{$sf2->id}", $output);
    }
}
// @codingStandardsIgnoreEnd
