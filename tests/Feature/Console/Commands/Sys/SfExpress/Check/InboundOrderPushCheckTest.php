<?php

namespace Tests\Feature\Console\Commands\Sys\SfExpress\Check;

use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfPushSuccessLog;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class InboundOrderPushCheckTest extends FeatureTestCase
{

    /**
     * @test 没有查找到系统订单
     */
    public function testHandleWhenNotOrder(): void
    {
        // 创建一个 SF 订单，指向不存在的系统订单
        $this->makeSfOrder(123456789, [
            'updated_at' => now()->subSeconds(300),
        ]);

        ob_start();
        Artisan::call('sys:sf:check:inbound-order-push-check');
        $output = ob_get_clean();
        $this->assertEmpty($output);
    }

    /**
     * 如果 sf 单存在-至美通单不存在 则跳过推送检查
     */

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
        ];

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
        Artisan::call('sys:sf:check:inbound-order-push-check');
        $output = ob_get_clean();
        $this->assertEmpty($output);
    }

    /**
     * 如果至美通系统订单处于已取消状态，而 SF 入库单的 delete_reason 标识为顺丰主动删除则不需要检查，没有异常信息
     */
    public function testHandleWhenCanceled(): void
    {
        $inboundOrder = factory(InboundOrder::class)->create(
            [
                'user_id' => '80000'
            ]
        );
        $inboundOrder->delete();
        $inboundOrder->updated_at = now()->subSeconds(300);
        $inboundOrder->save();
        $this->makeSfOrder($inboundOrder->id, [
            'updated_at' => now()->subSeconds(300),
            'state'      => SfInboundOrder::STATE_CANCELLED,
            'delete_reason' => SfInboundOrder::DELETE_SF_REASON
        ]);
        ob_start();
        Artisan::call('sys:sf:check:inbound-order-push-check');
        $output = ob_get_clean();
        $this->assertEmpty($output);
    }

    /**
     * 系统订单已经预约过，但是SF订单没有成功的推送预约状态的推送记录
     */
    public function testOnShelvesNonExpressMissingArrivedPush(): void
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => '80000'
        ]);
        $inboundOrder->state = InboundOrder::STATE_ON_SHELVES;
        $inboundOrder->entry_type = InboundOrder::TYPE_FULL;
        $inboundOrder->updated_at = now()->subSeconds(300);
        $inboundOrder->save();

        $sf = $this->makeSfOrder($inboundOrder->id, [
            'updated_at' => now()->subSeconds(300),
            'state'      => SfInboundOrder::STATE_ACCEPTED,
        ]);

        $take = factory(InboundOrderStocktake::class)->create([
            'source_id' => $inboundOrder->id,
            'user_id'   => 80000,
        ]);
        $take->status = InboundOrderStocktake::STATUS_FINISHED;
        $take->save();

        foreach ([SfInboundOrder::STATE_SF_UNLOAD, SfInboundOrder::STATE_SF_RECEIVED, SfInboundOrder::STATE_SF_SHELVED] as $state) {
            SfPushSuccessLog::create([
                'user_id'         => 80000,
                'sf_company_code' => 'ZMT',
                'push_type'       => config('sf_express.common_service.inbound-order-status-change.push_type'),
                'host'            => 'https://api.sf.com/status-change',
                'origin_host'     => 'https://api.sf.com/status-change',
                'append'          => [
                    'sf_inbound_order_id' => $sf->id,
                    'toSfState'           => $state,
                ],
                'request'         => [],
                'response'        => [],
                'push_id'         => 'PID-' . $this->faker->uuid,
            ]);
        }

        ob_start();
        Artisan::call('sys:sf:check:inbound-order-push-check');
        $output = ob_get_clean();
        $this->assertStringContainsString(
            "系统订单已经预约过，但是SF订单没有成功的推送预约状态的推送记录",
            $output
        );
    }

    /**
     * 没有任何 收货 状态(30) 的成功推送记录
     */
    public function testOnShelvesRequiredStateMissingReceived(): void
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => '80000'
        ]);
        $inboundOrder->state = InboundOrder::STATE_ON_SHELVES;
        $inboundOrder->entry_type = InboundOrder::TYPE_FULL;
        $inboundOrder->updated_at = now()->subSeconds(300);
        $inboundOrder->save();

        $sf = $this->makeSfOrder($inboundOrder->id, [
            'updated_at' => now()->subSeconds(300),
            'state'      => SfInboundOrder::STATE_ACCEPTED,
        ]);

        for ($i = 0; $i < 2; $i++) {
            $take = factory(InboundOrderStocktake::class)->create([
                'source_id' => $inboundOrder->id,
                'user_id'   => 80000,
            ]);
            $take->status = InboundOrderStocktake::STATUS_FINISHED;
            $take->save();
        }

        foreach ([SfInboundOrder::STATE_SF_UNLOAD, SfInboundOrder::STATE_SF_SHELVED] as $state) {
            for ($i = 0; $i < 2; $i++) {
                SfPushSuccessLog::query()->create([
                    'user_id'         => 80000,
                    'sf_company_code' => 'ZMT',
                    'push_type'       => config('sf_express.common_service.inbound-order-status-change.push_type'),
                    'host'            => 'https://api.sf.com/status-change',
                    'origin_host'     => 'https://api.sf.com/status-change',
                    'append'          => [
                        'sf_inbound_order_id' => $sf->id,
                        'toSfState'           => $state,
                    ],
                    'request'         => [],
                    'response'        => [],
                    'push_id'         => 'PID-' . $this->faker->uuid,
                ]);
            }
        }

        ob_start();
        Artisan::call('sys:sf:check:inbound-order-push-check');
        $output = ob_get_clean();
        $this->assertStringContainsString(
            "没有任何 收货 状态(30) 的成功推送记录",
            $output
        );
    }

    /**
     * 系统上架次数为 3 次，但 SF 卸货 状态(20) 推送成功次数为 2 次
     */
    public function testOnShelvesRequiredStateCountMismatchUnload(): void
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => '80000'
        ]);
        $inboundOrder->state = InboundOrder::STATE_ON_SHELVES;
        $inboundOrder->entry_type = InboundOrder::TYPE_FULL;
        $inboundOrder->updated_at = now()->subSeconds(300);
        $inboundOrder->save();

        $sf = $this->makeSfOrder($inboundOrder->id, [
            'updated_at' => now()->subSeconds(300),
            'state'      => SfInboundOrder::STATE_ACCEPTED,
        ]);

        for ($i = 0; $i < 3; $i++) {
            $take = factory(InboundOrderStocktake::class)->create([
                'source_id' => $inboundOrder->id,
                'user_id' => 80000,
            ]);
            $take->status = InboundOrderStocktake::STATUS_FINISHED;
            $take->save();
        }

        foreach ([SfInboundOrder::STATE_SF_RECEIVED, SfInboundOrder::STATE_SF_SHELVED] as $state) {
            for ($i = 0; $i < 3; $i++) {
                SfPushSuccessLog::create([
                    'user_id'         => 80000,
                    'sf_company_code' => 'ZMT',
                    'push_type'       => config('sf_express.common_service.inbound-order-status-change.push_type'),
                    'host'            => 'https://api.sf.com/status-change',
                    'origin_host'     => 'https://api.sf.com/status-change',
                    'append'          => [
                        'sf_inbound_order_id' => $sf->id,
                        'toSfState'           => $state,
                    ],
                    'request'         => [],
                    'response'        => [],
                    'push_id'         => 'PID-' . $this->faker->uuid,
                ]);
            }
        }
        for ($i = 0; $i < 2; $i++) {
            SfPushSuccessLog::create([
                'user_id'         => 80000,
                'sf_company_code' => 'ZMT',
                'push_type'       => config('sf_express.common_service.inbound-order-status-change.push_type'),
                'host'            => 'https://api.sf.com/status-change',
                'origin_host'     => 'https://api.sf.com/status-change',
                'append'          => [
                    'sf_inbound_order_id' => $sf->id,
                    'toSfState'           => SfInboundOrder::STATE_SF_UNLOAD,
                ],
                'request'         => [],
                'response'        => [],
                'push_id'         => 'PID-' . $this->faker->uuid,
            ]);
        }

        ob_start();
        Artisan::call('sys:sf:check:inbound-order-push-check');
        $output = ob_get_clean();
        $this->assertStringContainsString(
            "系统上架次数为 3 次，但 SF 卸货 状态(20) 推送成功次数为 2 次",
            $output
        );
    }

    /**
     * 系统订单已经关单，但是SF订单没有成功的推送关单详细的推送记录
     */
    public function testOnShelvesCloseDateWithoutDetailPush(): void
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => '80000'
        ]);
        $inboundOrder->state = InboundOrder::STATE_ON_SHELVES;
        $inboundOrder->entry_type = InboundOrder::TYPE_FULL;
        $inboundOrder->updated_at = now()->subSeconds(300);
        $inboundOrder->save();

        $this->makeSfOrder($inboundOrder->id, [
            'updated_at' => now()->subSeconds(300),
            'state'      => SfInboundOrder::STATE_ACCEPTED,
            'close_date' => now(),
        ]);
        $take = factory(InboundOrderStocktake::class)->create([
            'source_id' => $inboundOrder->id,
            'user_id'   => 80000,
        ]);
        $take->status = InboundOrderStocktake::STATUS_FINISHED;
        $take->save();


        ob_start();
        Artisan::call('sys:sf:check:inbound-order-push-check');
        $output = ob_get_clean();
        $this->assertStringContainsString(
            "系统订单已经关单，但是SF订单没有成功的推送关单详细的推送记录",
            $output
        );
    }

    /**
     * 系统订单已经上架15天，但是SF订单没有成功的推送关单详细的推送记录
     */
    public function testOnShelvesPutAwayOver15DaysWithoutDetailPush(): void
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => '80000'
        ]);
        $inboundOrder->state = InboundOrder::STATE_ON_SHELVES;
        $inboundOrder->entry_type = InboundOrder::TYPE_FULL;
        $inboundOrder->updated_at = now()->subSeconds(300);
        $inboundOrder->save();

        $this->makeSfOrder($inboundOrder->id, [
            'updated_at'    => now()->subSeconds(300),
            'state'         => SfInboundOrder::STATE_ACCEPTED,
            'put_away_date' => now()->subDays(16),
        ]);
        factory(InboundOrderStocktake::class)->create([
            'source_id' => $inboundOrder->id,
            'status'    => InboundOrderStocktake::STATUS_FINISHED,
        ]);
        ob_start();
        Artisan::call('sys:sf:check:inbound-order-push-check');
        $output = ob_get_clean();
        $this->assertStringContainsString(
            "系统订单已经上架15天，但是SF订单没有成功的推送关单详细的推送记录",
            $output
        );
    }
}
// @codingStandardsIgnoreEnd
