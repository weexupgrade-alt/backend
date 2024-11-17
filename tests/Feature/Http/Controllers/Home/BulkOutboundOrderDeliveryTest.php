<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Commodity;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/OutboundOrdersController.php
 */
class BulkOutboundOrderDeliveryTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @return void
     */
    public function testUpdateDeliveryAddressSuccess()
    {
        $bulkOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
            'user_id' => 80000,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOrder->id
        ]);
        $addr = factory(OrderAddress::class)->create([
            'orderable_id' => $delivery->id,
            'orderable_type' => BulkOutboundOrderDelivery::class
        ]);

        $data = [
            'country' => $this->faker->countryCode(),
            'company_name' => $this->faker->company(),
            'city' => $this->faker->city(),
            'street1' => $this->faker->streetAddress(),
            'postal_code' => $this->faker->numerify('######'),
        ];

        // 修改成功
        $this->postJson(route('home.outbound-order-delivery.address-save', $delivery->id), $data)
            ->assertStatus(200);
        $address = $addr->refresh()->toArray();
        foreach ($data as $key => $val) {
            $this->assertEquals($val, $address[$key]);
        }
        // 等待发货和完成的订单不能修改地址
        $states = [BulkOutboundOrder::STATE_WAITING_FOR_SHIP, BulkOutboundOrder::STATE_FINISHED, BulkOutboundOrder::STATE_UNCHARGED, BulkOutboundOrder::STATE_CHARGING];
        foreach ($states as $currState) {
            $bulkOrder->state = $currState;
            $bulkOrder->save();

            // 修改失败
            $this->postJson(route('home.outbound-order-delivery.address-save', $delivery->id), $data)
                ->assertStatus(422)
                ->assertSee('不能修改地址');
        }
    }
    /**
     * 自动获取label的批量转运，不能修改地址
     * @return void
     */
    public function testUpdateDeliveryAddressFail()
    {
        $bulkOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
            'user_id' => 80000,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'shipping_channel_key' => BulkOutboundOrderDelivery::TYPE_SHIPPING_CHANNEL_UPS,
            'order_id' => $bulkOrder->id
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'type' => 'box',
        ]);
        $addr = factory(OrderAddress::class)->create([
            'orderable_id' => $delivery->id,
            'orderable_type' => BulkOutboundOrderDelivery::class
        ]);

        $data = [
            'country' => $this->faker->countryCode(),
            'company_name' => $this->faker->company(),
            'city' => $this->faker->city(),
            'street1' => $this->faker->streetAddress(),
            'postal_code' => $this->faker->numerify('######'),
        ];

        $bulkOrder->state = OutboundOrder::STATE_WAITING_FOR_TRACKING;
        $bulkOrder->save();
        // 修改成功
        $this->postJson(route('home.outbound-order-delivery.address-save', $delivery->id), $data)
            ->assertStatus(200);
        $address = $addr->refresh()->toArray();
        foreach ($data as $key => $val) {
            $this->assertEquals($val, $address[$key]);
        }
        $box->label_image_url = 'example/path/label-image-url';
        $box->save();
        // 修改失败
        $this->postJson(route('home.outbound-order-delivery.address-save', $delivery->id), $data)
            ->assertStatus(422)
            ->assertSee('不能修改地址');
    }
}
