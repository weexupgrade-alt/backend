<?php

namespace Tests\Feature\Console\Commands\Sys\SfExpress\Check;

use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\SfExpress\SfPushSuccessLog;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;
use Illuminate\Foundation\Testing\WithFaker;

// @codingStandardsIgnoreStart
class CustomerLabelOrderPushCheckTest extends FeatureTestCase
{
    use WithFaker;

    /**
     * 构造一个最小可用的 SfCustomerLabelOrder 记录
     */
    private function makeSfOrder(int $outboundOrderId, array $overrides = []): SfCustomerLabelOrder
    {
        $base = [
            'outbound_order_id' => $outboundOrderId,
            'sf_user_id'        => 1,
            'user_id'           => 80000,
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => 'ZMT',
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            // 非空字段
            'shipment_id'       => 'SHP' . $this->faker->unique()->randomNumber(6, true),
            // 收件信息（非空）
            'receiver_company'  => 'ACME LTD',
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ];

        $updatedAt = $overrides['updated_at'] ?? now()->subSeconds(300);
        $state = $overrides['state'] ?? SfCustomerLabelOrder::STATE_ACCEPTED;
        unset($overrides['updated_at'], $overrides['state']);

        /** @var SfCustomerLabelOrder $sf */
        $sf = SfCustomerLabelOrder::create(array_replace($base, $overrides));
        // 创建后再更新状态与时间，避免状态机初始覆盖
        $sf->state = $state;
        $sf->updated_at = $updatedAt;
        $sf->save();

        return $sf;
    }

    /**
     * @test 系统单被删除但没有删除类推送日志
     */
    public function testHandleWhenOutboundDeletedButNoCancelPushLog(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        // 软删除后 updated_at 可能被更新，这里手动回写保证超出 gapTime
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $sf = $this->makeSfOrder($order->id, [
            'delete_reason' => null,
            'updated_at'    => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:custom-order-push-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "顺丰三方上传订单ID：{$sf->id}，至美通系统订单ID：{$order->id} 系统订单已经被删除，但是SF订单没有成功的推送删除状态变更的推送记录",
            $output
        );
    }

    /**
     * @test 系统单被删除且有删除类推送日志（成功路径）
     */
    public function testHandleWhenOutboundDeletedWithCancelPushLog(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $sf = $this->makeSfOrder($order->id, [
            'delete_reason' => null,
            'updated_at'    => now()->subSeconds(300),
        ]);

        // 写入一个合法的取消推送日志（使用硬编码字符串之一）
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => 'customer-label-order-system-rollback',
            'host'            => 'https://api.sf.com/cancel',
            'origin_host'     => 'https://api.sf.com/cancel',
            'append'          => [
                'sf_customer_label_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:custom-order-push-check');
        $output = ob_get_clean();

        // 不应有任何输出
        $this->assertSame('', $output);
    }

    /**
     * @test 系统单被删除且有确认失败推送日志（成功路径）
     */
    public function testHandleWhenOutboundDeletedWithConfirmFailPushLog(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $sf = $this->makeSfOrder($order->id, [
            'delete_reason' => null,
            'updated_at'    => now()->subSeconds(300),
        ]);

        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => 'sf-customer-label-order-confirm-fail',
            'host'            => 'https://api.sf.com/cancel',
            'origin_host'     => 'https://api.sf.com/cancel',
            'append'          => [
                'sf_customer_label_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:custom-order-push-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }

    /**
     * @test 系统单被删除且有管理员删除状态推送日志（成功路径）
     */
    public function testHandleWhenOutboundDeletedWithAdminDeletePushLog(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $sf = $this->makeSfOrder($order->id, [
            'delete_reason' => null,
            'updated_at'    => now()->subSeconds(300),
        ]);

        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => 'sf-customer-label-order-admin-delete-status',
            'host'            => 'https://api.sf.com/cancel',
            'origin_host'     => 'https://api.sf.com/cancel',
            'append'          => [
                'sf_customer_label_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:custom-order-push-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }

    /**
     * @test 系统单已完成但缺少完成状态变更推送日志
     */
    public function testHandleWhenOutboundFinishedButNoFinishPushLog(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_FINISHED;
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfOrder($order->id, [
            'updated_at' => now()->subSeconds(300),
        ]);

        // 仅写入“订单详情”推送日志，使之只缺少“完成状态变更”日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => config('sf_express.common_service.customer-label-order-detail-push.push_type'),
            'host'            => 'https://api.sf.com/detail',
            'origin_host'     => 'https://api.sf.com/detail',
            'append'          => [
                'sf_customer_label_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:custom-order-push-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "顺丰三方上传订单ID：{$sf->id}，至美通系统订单ID：{$order->id} 系统订单已经完成，但是SF订单没有成功的推送完成状态变更的推送记录",
            $output
        );
        // 不应提示缺少“订单详情”日志（因为已写入）
        $this->assertStringNotContainsString(
            "没有成功的推送订单详情的推送记录",
            $output
        );
    }

    /**
     * @test 系统单已完成但缺少订单详情推送日志
     */
    public function testHandleWhenOutboundFinishedButNoDetailPushLog(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_FINISHED;
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfOrder($order->id, [
            'updated_at' => now()->subSeconds(300),
        ]);

        // 仅写入“完成状态变更”推送日志，使之只缺少“订单详情”日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => config('sf_express.common_service.customer-label-order-status-change.push_type'),
            'host'            => 'https://api.sf.com/status-change',
            'origin_host'     => 'https://api.sf.com/status-change',
            'append'          => [
                'sf_customer_label_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:custom-order-push-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "顺丰三方上传订单ID：{$sf->id}，至美通系统订单ID：{$order->id} 系统订单已经完成，但是SF订单没有成功的推送订单详情的推送记录",
            $output
        );
        // 不应提示缺少“完成状态变更”日志（因为已写入）
        $this->assertStringNotContainsString(
            "没有成功的推送完成状态变更的推送记录",
            $output
        );
    }

    /**
     * @test 系统单被删除但 SF 操作删除原因（不需要推送）
     */
    public function testHandleWhenOutboundDeletedButSfOperationDeleteReason(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $this->makeSfOrder($order->id, [
            'delete_reason' => SfCustomerLabelOrder::DELETE_REASON_SF_OPERATION,
            'updated_at'    => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:custom-order-push-check');
        $output = ob_get_clean();

        // 不应有任何输出
        $this->assertSame('', $output);
    }

    /**
     * @test 成功用例：已完成且两类推送日志齐全，无任何输出
     */
    public function testHandleSuccess(): void
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_FINISHED;
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfOrder($order->id, [
            'updated_at' => now()->subSeconds(300),
        ]);

        // 写入完成状态变更日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => config('sf_express.common_service.customer-label-order-status-change.push_type'),
            'host'            => 'https://api.sf.com/status-change',
            'origin_host'     => 'https://api.sf.com/status-change',
            'append'          => [
                'sf_customer_label_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        // 写入订单详情日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => config('sf_express.common_service.customer-label-order-detail-push.push_type'),
            'host'            => 'https://api.sf.com/detail',
            'origin_host'     => 'https://api.sf.com/detail',
            'append'          => [
                'sf_customer_label_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:custom-order-push-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }
}
// @codingStandardsIgnoreEnd

