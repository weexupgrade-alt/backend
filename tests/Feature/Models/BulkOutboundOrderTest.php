<?php

namespace Tests\Feature\Models;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryItem;
use App\PackingMaterial;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class BulkOutboundOrderTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->user = $user;
    }

    /**
     * 测试自动分箱
     */
    public function testSubBoxes()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'weight' => $this->faker->numberBetween(1, 100),
            'length' => $this->faker->numberBetween(1, 100),
            'width' => $this->faker->numberBetween(1, 100),
            'height' => $this->faker->numberBetween(1, 100),
            'user_id' => $this->user->id,
        ]);

        $order = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_VC,
            'user_id' => $this->user->id,
        ]);

        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id
        ]);

        $packageWeight = 88;

        //初始化2个包材, 设置包材的长宽高刚好比商品的长宽高大一点， 又略有差异
        factory(PackingMaterial::class)->create([
            'weight' => $packageWeight,
            'length' => $commodity->length + 1,
            'width' => $commodity->width + 2,
            'height' => $commodity->height + 3
        ]);
        factory(PackingMaterial::class)->create([
            'weight' => $packageWeight,
            'length' => $commodity->length + 4,
            'width' => $commodity->width + 5,
            'height' => $commodity->height + 6,
        ]);

        // 初始化订单商品
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $order->subBoxes();

        // 分箱之后的 box 的 weight字段，应当等于商品的 weight + 包材的 weight
        $box = BulkOutboundOrderDeliveryBox::latest()->first();
        if ($box->packing_material_id) {
            $this->assertEquals($commodity->weight + $packageWeight, $box->getAttributes()['weight']);
        } else {
            $this->assertEquals($commodity->weight, $box->getAttributes()['weight']);
        }
    }
}
