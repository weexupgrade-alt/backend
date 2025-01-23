<?php

namespace Tests\Feature\Models;

use App\BulkOutboundOrder;
use App\Commodity;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\PackingMaterial;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class BulkOutboundOrderDeliveryBoxTest extends FeatureTestCase
{
    use DatabaseTransactions;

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
     * 测试 box 的 weight 应该就等于 box 的 getWeightAttribute , 而不等于表里的 weight
     */
    public function testWeight()
    {
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD
        ]);
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $weightInTable = 12345;

        $packing = factory(PackingMaterial::class)->create();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'weight' => $weightInTable,
            'packing_material_id' => $packing->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $this->assertEquals($box->weight, $box->calculateBoxTotalWeight() + $packing->weight);
        $this->assertNotEquals($box->weight, $weightInTable);
    }

    public function testGetLabelImageUrlFedExGRD()
    {
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD
        ]);
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $weightInTable = 12345;

        $packing = factory(PackingMaterial::class)->create();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'weight' => $weightInTable,
            'packing_material_id' => $packing->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $box->setAttribute('label_image_url', '/label-image-of-test/2023/10/5a88e506-16db-4b72-8666-e79d961e7e5b.pdf');
        $this->assertStringContainsString('x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800', $box->getLabelImageUrl());
    }

    public function testGetLabelImageUrlFedExGRDLARGE()
    {
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD
        ]);
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
        ]);
        $weightInTable = 12345;

        $packing = factory(PackingMaterial::class)->create();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'weight' => $weightInTable,
            'packing_material_id' => $packing->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $box->setAttribute('label_image_url', '/label-image-of-test/2023/10/5a88e506-16db-4b72-8666-e79d961e7e5b.pdf');
        $this->assertStringContainsString('x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800', $box->getLabelImageUrl());
    }
}
