<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\PackingMaterial;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Exceptions\LogicException;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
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
        $bulkOutboundOrder = factory(Outboundorder::class)->create([
            'type' => OutboundOrder::TYPE_BILL_TO_THIRD
        ]);
        $weightInTable = 12345;

        $packing = factory(PackingMaterial::class)->create();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
           'order_id' => $bulkOutboundOrder->id,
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
        $bulkOutboundOrder = factory(Outboundorder::class)->create([
            'type' => OutboundOrder::TYPE_BILL_TO_THIRD,
        ]);
        $weightInTable = 12345;

        $packing = factory(PackingMaterial::class)->create();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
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
        $bulkOutboundOrder = factory(Outboundorder::class)->create([
            'type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
        ]);
        $weightInTable = 12345;

        $packing = factory(PackingMaterial::class)->create();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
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


    /**
     * PAC_SS 渠道应当无法获得 label, 需要抛出异常
     */
    public function testGetLabelWhilePACSS()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'PAC_SS',
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('订单渠道为 PAC_SS, 不支持自动获取 label');

        $box->getLabel();
    }
}
// @codingStandardsIgnoreEnd
