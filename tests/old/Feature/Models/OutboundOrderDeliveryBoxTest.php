<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\Kafka\OutboundOrderDeliveryBoxLabelImageToPdf;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\PackingMaterial;
use App\Services\Internal\Logistics\FedExLarge;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class OutboundOrderDeliveryBoxTest extends FeatureTestCase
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
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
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
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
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
        $this->assertStringContainsString('/label-image-of-test/2023/10/5a88e506-16db-4b72-8666-e79d961e7e5b.pdf', $box->getLabelImageUrl());
    }

    public function testGetLabelImageUrlFedExGRDLARGE()
    {
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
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
        $this->assertStringContainsString('/label-image-of-test/2023/10/5a88e506-16db-4b72-8666-e79d961e7e5b.pdf', $box->getLabelImageUrl());
        $this->assertStringContainsString('?x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800', $box->getLabelImageUrl());

        $bulkOutboundOrder->order_type = OutboundOrder::TYPE_TRANSFER;
        $bulkOutboundOrder->shipping_channel_key = 'ZIPTO_EXP';
        $bulkOutboundOrder->save();
        $box->meta = [
            'ups_label' => true,
        ];
        $box->save();
        $box->refresh();
        $this->assertStringContainsString('?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800', $box->getLabelImageUrl());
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

    /**
     * 成功
     */
    public function testGetLabelSuccess()
    {
        Queue::fake();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $outboundOrder->id,
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $api = Mockery::mock(FedExLarge::class, function (MockInterface $mock) {
            $mock->shouldReceive('getLabel')->twice()->andReturn([
                'labelUrl' => $this->faker->word(),
                'trackingNumber' => $this->faker->word(),
            ]);
            $labelInfo = [
                'shipFrom' => [
                    'name' => 'SZSYFSYYXGS-81028',
                    'address1' => '1111 W 35th St',
                    'address2' => 'Unit 101 / Dock 21',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'country' => 'US',
                    'postalCode' => '60609',
                    'meta' => [
                        'companyName' => 'ZIPTO'
                    ]
                ],
                'shipTo' => [
                    'name' => 'Noah Daniel',
                    'companyName' => '',
                    'address1' => '14028 lemon valley AVE',
                    'address2' => '',
                    'country' => 'US',
                    'city' => 'Eastvale',
                    'state' => 'CA',
                    'postalCode' => '92880',
                    'meta' => []
                ],
                'package' => [
                    'packageId' => 'O8102825110500010',
                    'packageDescription' => 'YF-D071C-075',
                    'packageCount' => 1,
                    'items' => [
                        [
                            'sku' => 'YF-D071C-075',
                            'itemDescription' => 'toy',
                            'unitPrice' => '4.80',
                            'count' => 1
                        ]
                    ],
                    'weight' => [
                        'units' => 'lb',
                        'value' => 1.1
                    ],
                    'dimensions' => [
                        'length' => '9.1',
                        'width' => '4.3',
                        'height' => '3.1',
                        'units' => 'in'
                    ],
                    'meta' => [
                        'reference1' => 'XM33G4N84613'
                    ]
                ],
                'payment' => []
            ];
            $mock->shouldReceive('getLabelInfoForMd5')->twice()->andReturn($labelInfo);
        });

        $this->setPrivateValue($box, 'api', $api);
        $box->getLabel();
        Queue::assertPushedOn('file-service', OutboundOrderDeliveryBoxLabelImageToPdf::class);

        $outboundOrder->shipping_channel_key = 'ZIPTO_EXP';
        $outboundOrder->save();

        $box->getLabel();
        Queue::assertPushedOn('file-service', OutboundOrderDeliveryBoxLabelImageToPdf::class);
    }

    /**
     * 失败
     */
    public function testGetLabelFail()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $outboundOrder->id,
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $this->expectException(LogicException::class);
        $box->getLabel();
    }
}
// @codingStandardsIgnoreEnd
