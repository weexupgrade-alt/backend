<?php

namespace Tests\Feature\Console\Commands\Sys\SfExpress\Check;

use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Support\Facades\Artisan;
use Tests\FeatureTestCase;
use Illuminate\Foundation\Testing\WithFaker;

// @codingStandardsIgnoreStart
class CustomerLabelOrderStatusCheckTest extends FeatureTestCase
{
    use WithFaker;

    /**
     * 构造一个最小可用的 SfCustomerLabelOrder 记录
     */
    private function makeSfOrder(int $outboundOrderId, array $overrides = []): SfCustomerLabelOrder
    {
        // 先创建基础数据（不覆盖 state，模型默认初始态为 draft）
        $base = [
            'outbound_order_id' => $outboundOrderId,
            'sf_user_id'        => 1,
            'user_id'           => 80000,
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => 'ZMT',
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            // 非空约束字段：shipment_id
            'shipment_id'       => 'SHP' . $this->faker->unique()->randomNumber(6, true),
            // 收件信息（非空）
            'receiver_company'  => 'ACME LTD',
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ];

        // 从 overrides 取出特殊字段
        $updatedAt = $overrides['updated_at'] ?? now()->subSeconds(300);
        $state = $overrides['state'] ?? SfCustomerLabelOrder::STATE_ACCEPTED;
        unset($overrides['updated_at'], $overrides['state']);

        /** @var SfCustomerLabelOrder $sf */
        $sf = SfCustomerLabelOrder::create(array_replace($base, $overrides));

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
        Artisan::call('sys:sf:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("SF订单表：sf_customer_label_orders，对应id：{$sf->id}，关联的至美通系统订单id：{$sf->outbound_order_id}，在系统内不存在", $output);
    }

    /**
     * @test 此状态不存在于状态列表内
     */
    public function testHandleWhenNotInStateList(): void
    {
        $sf = $this->makeSfOrder(987654321, [
            'state'      => 'zpc',
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("SF订单表：sf_customer_label_orders，对应id：{$sf->id}，状态为：zpc，此状态不存在于状态列表内", $output);
    }

    /**
     * @test 已经取消但删除状态不一致
     */
    public function testHandleWhenCanceledButNotDelete(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfOrder($order->id, [
            'state'      => SfCustomerLabelOrder::STATE_CANCELLED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF订单表：sf_customer_label_orders，对应id：{$sf->id}，状态为已取消，但关联的至美通系统订单id：{$order->id}，两者删除状态不一致",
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

        $sf = $this->makeSfOrder($order->id, [
            'state'      => SfCustomerLabelOrder::STATE_SHIPPED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF订单表：sf_customer_label_orders，对应id：{$sf->id}，状态为{$sf->state}，但关联的至美通系统订单id：{$order->id}，状态为：{$order->state}，两者状态不一致",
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

        $sf = $this->makeSfOrder($order->id, [
            'state'      => SfCustomerLabelOrder::STATE_ACCEPTED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "SF订单表：sf_customer_label_orders，对应id：{$sf->id}，状态为{$sf->state}，但关联的至美通系统订单id：{$order->id}，状态为：{$order->state}，两者状态不一致",
            $output
        );
    }

    /**
     * @test 成功用例：无任何输出
     */
    public function testHandleSuccess(): void
    {
        // 接单中 + 系统单中间态
        $order1 = factory(OutboundOrder::class)->create();
        $order1->state = OutboundOrder::STATE_SORTED;
        $order1->updated_at = now()->subSeconds(300);
        $order1->save();
        $this->makeSfOrder($order1->id, [
            'state'      => SfCustomerLabelOrder::STATE_ACCEPTED,
            'updated_at' => now()->subSeconds(300),
        ]);

        // 已发运 + 系统单已完成
        $order2 = factory(OutboundOrder::class)->create();
        $order2->state = OutboundOrder::STATE_FINISHED;
        $order2->updated_at = now()->subSeconds(300);
        $order2->save();
        $this->makeSfOrder($order2->id, [
            'state'      => SfCustomerLabelOrder::STATE_SHIPPED,
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:order-status-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }
}
// @codingStandardsIgnoreEnd

