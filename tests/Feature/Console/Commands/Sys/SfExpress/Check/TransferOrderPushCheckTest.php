<?php

namespace Tests\Feature\Console\Commands\Sys\SfExpress\Check;

use App\Models\SfExpress\SfPushSuccessLog;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class TransferOrderPushCheckTest extends FeatureTestCase
{
    use WithFaker;

    /**
     * 构造一个最小可用的 SfTransferOrder 记录
     */
    private function makeSfTransferOrder(int $outboundOrderId, array $overrides = []): SfTransferOrder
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
        $state = $overrides['state'] ?? SfTransferOrder::STATE_ACCEPTED;
        unset($overrides['updated_at'], $overrides['state']);

        /** @var SfTransferOrder $sf */
        $sf = SfTransferOrder::create(array_replace($base, $overrides));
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
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        // 软删除后 updated_at 可能被更新，这里手动回写保证超出 gapTime
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $sf = $this->makeSfTransferOrder($order->id, [
            'delete_reason' => null,
            'updated_at'    => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "顺丰批量中转订单ID：{$sf->id}，至美通系统订单ID：{$order->id} 系统订单已经被删除，但是SF批量中转订单没有成功的推送删除状态变更的推送记录",
            $output
        );
    }

    /**
     * @test 系统单被删除且有确认失败推送日志（成功路径）
     */
    public function testHandleWhenOutboundDeletedWithConfirmFailPushLog(): void
    {
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $sf = $this->makeSfTransferOrder($order->id, [
            'delete_reason' => null,
            'updated_at'    => now()->subSeconds(300),
        ]);

        // 写入确认失败推送日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => 'sf-transfer-order-confirm-fail',
            'host'            => 'https://api.sf.com/cancel',
            'origin_host'     => 'https://api.sf.com/cancel',
            'append'          => [
                'sf_transfer_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }

    /**
     * @test 系统单被删除且有管理员删除状态推送日志（成功路径）
     */
    public function testHandleWhenOutboundDeletedWithAdminDeletePushLog(): void
    {
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $sf = $this->makeSfTransferOrder($order->id, [
            'delete_reason' => null,
            'updated_at'    => now()->subSeconds(300),
        ]);

        // 写入管理员删除状态推送日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => 'sf-transfer-order-admin-delete-status',
            'host'            => 'https://api.sf.com/cancel',
            'origin_host'     => 'https://api.sf.com/cancel',
            'append'          => [
                'sf_transfer_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }

    /**
     * @test 系统单被删除但 SF 操作删除原因（不需要推送）
     */
    public function testHandleWhenOutboundDeletedButSfOperationDeleteReason(): void
    {
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $this->makeSfTransferOrder($order->id, [
            'delete_reason' => SfTransferOrder::DELETE_REASON_SF_OPERATION,
            'updated_at'    => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        // 不应有任何输出
        $this->assertSame('', $output);
    }

    /**
     * @test 系统单已完成但缺少完成状态变更推送日志
     */
    public function testHandleWhenOutboundFinishedButNoFinishPushLog(): void
    {
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->state = OutboundOrder::STATE_FINISHED;
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfTransferOrder($order->id, [
            'updated_at' => now()->subSeconds(300),
        ]);

        // 仅写入"订单详情"推送日志，使之只缺少"完成状态变更"日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => config('sf_express.common_service.transfer-order-detail-push.push_type'),
            'host'            => 'https://api.sf.com/detail',
            'origin_host'     => 'https://api.sf.com/detail',
            'append'          => [
                'sf_transfer_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "顺丰批量中转订单ID：{$sf->id}，至美通系统订单ID：{$order->id} 系统订单已经完成，但是SF批量中转订单没有成功的推送完成状态变更的推送记录",
            $output
        );
        // 不应提示缺少"订单详情"日志（因为已写入）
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
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->state = OutboundOrder::STATE_FINISHED;
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfTransferOrder($order->id, [
            'updated_at' => now()->subSeconds(300),
        ]);

        // 仅写入"完成状态变更"推送日志，使之只缺少"订单详情"日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => config('sf_express.common_service.transfer-order-status-change.push_type'),
            'host'            => 'https://api.sf.com/status-change',
            'origin_host'     => 'https://api.sf.com/status-change',
            'append'          => [
                'sf_transfer_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "顺丰批量中转订单ID：{$sf->id}，至美通系统订单ID：{$order->id} 系统订单已经完成，但是SF批量中转订单没有成功的推送订单详情的推送记录",
            $output
        );
        // 不应提示缺少"完成状态变更"日志（因为已写入）
        $this->assertStringNotContainsString(
            "没有成功的推送完成状态变更的推送记录",
            $output
        );
    }

    /**
     * @test 成功用例：已完成且两类推送日志齐全，无任何输出
     */
    public function testHandleSuccess(): void
    {
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->state = OutboundOrder::STATE_FINISHED;
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfTransferOrder($order->id, [
            'updated_at' => now()->subSeconds(300),
        ]);

        // 写入完成状态变更日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => config('sf_express.common_service.transfer-order-status-change.push_type'),
            'host'            => 'https://api.sf.com/status-change',
            'origin_host'     => 'https://api.sf.com/status-change',
            'append'          => [
                'sf_transfer_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        // 写入订单详情日志
        SfPushSuccessLog::create([
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'push_type'       => config('sf_express.common_service.transfer-order-detail-push.push_type'),
            'host'            => 'https://api.sf.com/detail',
            'origin_host'     => 'https://api.sf.com/detail',
            'append'          => [
                'sf_transfer_order_id' => $sf->id,
            ],
            'request'         => [],
            'response'        => [],
            'push_id'         => 'PID-' . $this->faker->uuid,
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        $this->assertSame('', $output);
    }

    /**
     * @test 订单在 gapTime 内更新时不进行检查
     */
    public function testHandleWhenOutboundUpdatedWithinGapTime(): void
    {
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->state = OutboundOrder::STATE_FINISHED;
        // 在 gapTime (120秒) 内更新
        $order->updated_at = now()->subSeconds(60);
        $order->save();

        $this->makeSfTransferOrder($order->id, [
            'updated_at' => now()->subSeconds(60),
        ]);

        // 不写入任何推送日志

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        // 由于在 gapTime 内，不应有任何输出
        $this->assertSame('', $output);
    }

    /**
     * @test SfTransferOrder 找不到关联的 OutboundOrder 时跳过检查
     */
    public function testHandleWhenOutboundOrderNotFound(): void
    {
        // 创建一个不存在于 outbound_orders 表的 ID
        $nonExistentOutboundOrderId = 999999999;

        $this->makeSfTransferOrder($nonExistentOutboundOrderId, [
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        // 找不到 OutboundOrder 时跳过检查，不应有任何输出
        $this->assertSame('', $output);
    }

    /**
     * @test 系统单已完成但两类推送日志都缺少
     */
    public function testHandleWhenOutboundFinishedButMissingBothPushLogs(): void
    {
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->state = OutboundOrder::STATE_FINISHED;
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $sf = $this->makeSfTransferOrder($order->id, [
            'updated_at' => now()->subSeconds(300),
        ]);

        // 不写入任何推送日志

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        // 应该同时报两个错误
        $this->assertStringContainsString(
            "顺丰批量中转订单ID：{$sf->id}，至美通系统订单ID：{$order->id} 系统订单已经完成，但是SF批量中转订单没有成功的推送完成状态变更的推送记录",
            $output
        );
        $this->assertStringContainsString(
            "顺丰批量中转订单ID：{$sf->id}，至美通系统订单ID：{$order->id} 系统订单已经完成，但是SF批量中转订单没有成功的推送订单详情的推送记录",
            $output
        );
    }

    /**
     * @test 非完成状态的订单不检查推送日志
     */
    public function testHandleWhenOutboundNotFinishedState(): void
    {
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        // 使用非完成状态
        $order->state = OutboundOrder::STATE_DRAFT;
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        $this->makeSfTransferOrder($order->id, [
            'updated_at' => now()->subSeconds(300),
        ]);

        // 不写入任何推送日志

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        // 非完成状态的订单不应报错
        $this->assertSame('', $output);
    }

    /**
     * @test 软删除的 SfTransferOrder 也会被检查
     */
    public function testHandleWhenSfTransferOrderSoftDeleted(): void
    {
        $order = factory(OutboundOrder::class)->create(['order_type' => ShippingOrder::TYPE_TRANSFER]);
        $order->updated_at = now()->subSeconds(300);
        $order->save();
        $order->delete();
        DB::table('outbound_orders')->where('id', $order->id)->update(['updated_at' => now()->subSeconds(300)]);

        $sf = $this->makeSfTransferOrder($order->id, [
            'delete_reason' => null,
            'updated_at'    => now()->subSeconds(300),
        ]);

        // 软删除 SfTransferOrder
        $sf->delete();

        ob_start();
        Artisan::call('sys:sf:check:transfer-order-push-check');
        $output = ob_get_clean();

        // 软删除的 SfTransferOrder 也应该被检查
        $this->assertStringContainsString(
            "顺丰批量中转订单ID：{$sf->id}，至美通系统订单ID：{$order->id} 系统订单已经被删除，但是SF批量中转订单没有成功的推送删除状态变更的推送记录",
            $output
        );
    }
}
// @codingStandardsIgnoreEnd
