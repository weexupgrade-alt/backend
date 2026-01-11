<?php

namespace Tests\Unit\Models;

use App\Helper;
use App\Models\LabelChangeLog;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\Services\Internal\Label\LabelService;
use App\Services\Internal\Notify\Feishu;
use App\ShippingChannel;
use App\TransferOrderDeliveryBoxShippingAdapter;
use App\User;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class OutboundOrderBoxTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $user = User::query()->first();
        $this->mockUserPanel($user->getAttributes());
        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });
    }


    public function testSetLabelImageUrlAttribute()
    {
        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);
        $box = factory(OutboundOrderBox::class)->create([
            'order_id' => $order->id,
            'label_image_url' => config('filesystems.disks.oss.domains') . '/' . 'label-of-pdfs/2024/12/b0571628-cbad-4c04-b9ac-9a51be998210.pdf',
        ]);
        $this->assertDatabaseHas('outbound_order_boxes', [
            'id' => $box->id,
            'label_image_url' => 'label-of-pdfs/2024/12/b0571628-cbad-4c04-b9ac-9a51be998210.pdf',
        ]);
    }

    /**
     * 测试 labelChangeLogs 关联关系
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testLabelChangeLogsSuccess()
    {
        $outboundOrderBox = factory(OutboundOrderBox::class)->create();
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrderBox::class,
            'orderable_id' => $outboundOrderBox->id,
            'change_type' => 'getlabel',
        ]);

        $this->assertTrue($outboundOrderBox->labelChangeLogs()->where('change_type', 'getlabel')->exists());
    }

    /**
     * @return void
     */
    public function testGetLabelSuccess()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });
        $box = factory(OutboundOrderBox::class)->create();
        $order = $box->order;
        $order->order_type = OutboundOrder::TYPE_TRANSFER;
        $order->save();

        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
            $mock->shouldReceive('getLabel')->once()->andReturn([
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
            $mock->shouldReceive('getLabelInfoForMd5')->once()->andReturn($labelInfo);
        });
        $this->setPrivateValue($box, 'api', $shippingChannel);
        $box->getLabel();

        $box->refresh();
        $this->assertEquals($box->label_md5, 'getlabel-73cdf8ebaab04aacb2441f31dbcf9a61-' . $box->order->orderId . '-' . $box->id);

        // 检查 label_change_logs 是否保存
        $this->assertDatabaseHas('label_change_logs', [
            'orderable_id' => $box->id,
            'orderable_type' => OutboundOrderBox::class,
            'change_type' => 'getlabel',
            'label_image_url' => $box->getRawOriginal('label_image_url'),
            'label_md5' => $box->label_md5,
        ]);
    }

    /**
     * 测试 label 一致性检查
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testValidateLabelConsistencySuccess()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });

        $outboundOrderBox = factory(OutboundOrderBox::class)->create([
            'label_image_url' => $this->faker->word(),
        ]);
        $outboundOrderBox->order->order_type = OutboundOrder::TYPE_TRANSFER;
        $outboundOrderBox->order->save();

        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrderBox->order_id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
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
            $mock->shouldReceive('getLabelInfoForMd5')->times(0)->andReturn($labelInfo);
        });
        $this->setPrivateValue($outboundOrderBox->order, 'api', $shippingChannel);

        // 获取 label
        // 构造 label_md5 信息并保存
        $channel = $outboundOrderBox->order->getShippingChannel();
        $adapter = new TransferOrderDeliveryBoxShippingAdapter($outboundOrderBox, $channel);
        $api = $channel->getApiClassInstance($adapter);

        // 三方支付
        if ($outboundOrderBox->isBillThirdParty()) {
            $api->setBillThirdPartyInApi($outboundOrderBox->order->order_type);
        }

        $labelInfo = $api->getLabelInfoForMd5();
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $outboundOrderBox->order->orderId . '-' . $outboundOrderBox->id);
        $outboundOrderBox->label_md5 = $labelMd5Suffix;
        $outboundOrderBox->save();

        // 匹配
        $url1 = config('filesystems.disks.oss.domains') . "/test-{$labelMd5Suffix}.png?hei=ha";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrderBox::class,
            'orderable_id' => $outboundOrderBox->id,
            'change_type' => 'getlabel',
            'label_md5' => $outboundOrderBox->label_md5,
            'label_image_url' => $url1,
        ]);
        $outboundOrderBox->label_image_url = $url1;
        $outboundOrderBox->save();
        $this->assertStringContainsString($url1, $outboundOrderBox->label_image_url);

        // 不匹配，第一阶段允许更新
        $url2 = config('filesystems.disks.oss.domains') . "/test-{$labelMd5Suffix}-1?hei=ha";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrderBox::class,
            'orderable_id' => $outboundOrderBox->id,
            'change_type' => 'getlabel',
            'label_md5' => $outboundOrderBox->label_md5,
            'label_image_url' => $url2,
        ]);
        $outboundOrderBox->label_image_url = $url2;
        $outboundOrderBox->save();
        $this->assertStringContainsString($url2, $outboundOrderBox->label_image_url);

        // 其他类型
        $url5 = config('filesystems.disks.oss.domains') . "/test-other-type-2.png";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrderBox::class,
            'orderable_id' => $outboundOrderBox->id,
            'change_type' => 'other-type',
            'label_md5' => $outboundOrderBox->label_md5,
            'label_image_url' => $url5,
        ]);
        $outboundOrderBox->label_image_url = $url5;
        $outboundOrderBox->save();
        $this->assertStringContainsString($url5, $outboundOrderBox->label_image_url);
    }

    /**
     * 测试重命名 label_image_url 成功
     * @group OutboundOrders
     */
    public function testRenameLabelImageUrlSuccess()
    {
        $box = factory(OutboundOrderDeliveryBox::class)->create();
        $order = $box->order;
        $order->order_type = OutboundOrder::TYPE_TRANSFER;
        $order->save();

        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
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
            $mock->shouldReceive('getLabelInfoForMd5')->andReturn($labelInfo);
        });
        $this->setPrivateValue($box, 'api', $shippingChannel);

        $labelInfo = $box->getLabelInfoForMd5();
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $box->order->orderId . '-' . $box->id);

        $originUrl = Helper::uploadOss(base_path('tests/Unit/testFile.png'), 'tests/Unit/testFile.png');
        $res = $box->renameLabelImageUrl($originUrl);

        // 检查是否包含 labelMd5Suffix
        $this->assertStringContainsString($labelMd5Suffix, $res);

        // 删重新命名后的文件
        Helper::deleteOssFile($res);

        // 检查是否保存了 label_change_logs
        $this->assertDatabaseHas('label_change_logs', [
            'orderable_type' => OutboundOrderDeliveryBox::class,
            'orderable_id' => $box->id,
            'change_type' => 'getlabel',
            'label_md5' => $box->label_md5,
            'label_image_url' => $res,
        ]);
    }

    /**
     * 测试 getLabelInfoForMd5 方法 当 shipping_channel_key 为 PAC_SS 时是否能成功获取 label 信息
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testGetLabelInfoForMd5WithPacssSuccess()
    {
        $outboundOrderBox = factory(OutboundOrderDeliveryBox::class)->create([
            'tracking_no' => '12345678901234567890123456789012',
        ]);

        $outboundOrderBox->order->shipping_channel_key = 'PAC_SS';
        $outboundOrderBox->order->save();

        $labelInfo = $outboundOrderBox->getLabelInfoForMd5();
        $this->assertContains('12345678901234567890123456789012', $labelInfo);
    }
}
