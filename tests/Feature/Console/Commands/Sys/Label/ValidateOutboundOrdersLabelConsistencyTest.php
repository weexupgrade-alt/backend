<?php

namespace Tests\Feature\Console\Commands\Sys\Label;

use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\ReturnOrder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class ValidateOutboundOrdersLabelConsistencyTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
    }

    /**
     * 测试混合拣货作业超时自动回滚
     * @group Robots/Commands
     */
    public function testHandleSuccess()
    {
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'label_md5' => $this->faker->md5,
            'label_image_url' => $this->faker->word(),
        ]);
        $order1->state = OutboundOrder::STATE_SORTED;
        $order1->save();

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'label_md5' => $this->faker->md5,
            'label_image_url' => $this->faker->word(),
        ]);
        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->save();

        $order3 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'label_md5' => $this->faker->md5,
            'label_image_url' => $this->faker->word(),
        ]);
        $order3->state = OutboundOrder::STATE_SORTING;
        $order3->save();

        // 转运订单
        for ($i = 0; $i < 4; $i++) {
            $box = factory(OutboundOrderDeliveryBox::class)->create([
                'label_md5' => $this->faker->md5,
                'label_image_url' => $this->faker->word(),
            ]);
            $box->order->order_type = OutboundOrder::TYPE_TRANSFER;
            $box->order->state = OutboundOrder::STATE_SORTING;
            $box->order->save();
        }

        // 退件单
        for ($i = 0; $i < 4; $i++) {
            $returnOrder = factory(ReturnOrder::class)->create([
                'label_md5' => $this->faker->md5,
                'label_image_url' => $this->faker->word(),
            ]);
            $returnOrder->state = ReturnOrder::STATE_CONFIRMED;
            $returnOrder->save();
        }

        $this->artisan('label:validate-outbound-orders-label-consistency')
        ->assertSuccessful();
    }
}
