<?php

namespace Tests\Unit\Models;

use App\Helper;
use App\Models\LabelChangeLog;
use App\OrderAddress;
use App\ReturnOrder;
use App\Services\Internal\Label\LabelService;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Mockery;
use Tests\TestCase;

class ReturnOrderTest extends TestCase
{
    use WithFaker;

    protected $returnOrder;
    public $user;
    protected $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = Mockery::mock(User::class);
        $this->warehouse = Mockery::mock(Warehouse::class);
        $this->returnOrder = new ReturnOrder([
            'user_id' => 1,
            'warehouse_id' => 1,
            'state' => ReturnOrder::STATE_DRAFT,
        ]);
        $this->returnOrder->setRelation('user', $this->user);
        $this->returnOrder->setRelation('warehouse', $this->warehouse);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Mockery::close();
    }

    public function testGetUserActions()
    {
        $class = new \ReflectionClass(ReturnOrder::class);
        $method = $class->getMethod('getUserActions');
        $method->setAccessible(true);

        // Test draft state
        $this->returnOrder->state = ReturnOrder::STATE_DRAFT;
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['edit', 'confirm', 'delete'], $actions);

        // Test confirmed state
        $this->returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $actions = $method->invoke($this->returnOrder);
        if (!$this->returnOrder->isUserDefinedChannelOrder()) {
            $this->assertEquals(['view', 'download-label'], $actions);
        } else {
            $this->assertEquals(['view', 'edit-tracking'], $actions);
        }

        // Test finished state
        $this->returnOrder->state = ReturnOrder::STATE_FINISHED;
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view'], $actions);

        // Test deleted state
        $this->returnOrder->deleted_at = now();
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetAdminActions()
    {
        $class = new \ReflectionClass(ReturnOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        // Test draft state
        $this->returnOrder->state = ReturnOrder::STATE_DRAFT;
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view', 'delete'], $actions);

        // Test confirmed state
        $this->returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $actions = $method->invoke($this->returnOrder);
        $expected = ['view'];
        if (!$this->returnOrder->allMounted()) {
            $expected[] = 'put-away';
        }
        $this->assertEquals($expected, $actions);

        // Test finished state
        $this->returnOrder->state = ReturnOrder::STATE_FINISHED;
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view'], $actions);

        // Test deleted state
        $this->returnOrder->deleted_at = now();
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view'], $actions);
    }

    /**
     * 测试 labelChangeLogs 关联关系
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testLabelChangeLogsSuccess()
    {
        $returnOrder = $this->returnOrder;
        $returnOrder->id = 2343243243245645645;

        factory(LabelChangeLog::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
            'change_type' => 'getlabel',
        ]);

        $this->assertTrue($returnOrder->labelChangeLogs()->where('change_type', 'getlabel')->exists());
    }

    /**
     * @return void
     */
    public function testGetLabelSuccess()
    {
        $returnOrder = factory(ReturnOrder::class)->create();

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
        $this->setPrivateValue($returnOrder, 'api', $shippingChannel);
        $returnOrder->getLabel();

        $returnOrder->refresh();
        $this->assertEquals($returnOrder->label_md5, 'getlabel-73cdf8ebaab04aacb2441f31dbcf9a61-' . $returnOrder->orderId);

        // 检查 label_change_logs 是否保存
        $this->assertDatabaseHas('label_change_logs', [
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'change_type' => 'getlabel',
            'label_image_url' => $returnOrder->getRawOriginal('label_image_url'),
            'label_md5' => $returnOrder->label_md5,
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
        $returnOrder = factory(ReturnOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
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
            $mock->shouldReceive('getLabelInfoForMd5')->andReturn($labelInfo);
        });
        $this->setPrivateValue($returnOrder, 'api', $shippingChannel);

        // 获取 label
        // 构造 label_md5 信息并保存
        $labelInfo = $returnOrder->getLabelInfoForMd5();
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $returnOrder->orderId);
        $returnOrder->label_md5 = $labelMd5Suffix;
        $returnOrder->save();

        // 匹配
        $url1 = config('filesystems.disks.oss.domains') . "/test-{$labelMd5Suffix}?hei=ha";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
            'change_type' => 'getlabel',
            'label_md5' => $returnOrder->label_md5,
            'label_image_url' => $url1,
        ]);
        $returnOrder->label_image_url = $url1;
        $returnOrder->save();
        $this->assertStringContainsString($url1, $returnOrder->label_image_url);

        // 不匹配，第一阶段允许更新
        $url2 = config('filesystems.disks.oss.domains') . "/test-{$labelMd5Suffix}-1.png?hei=ha";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
            'change_type' => 'getlabel',
            'label_md5' => $returnOrder->label_md5,
            'label_image_url' => $url2,
        ]);
        $returnOrder->label_image_url = $url2;
        $returnOrder->save();
        $this->assertStringContainsString($url2, $returnOrder->label_image_url);

        // 其他类型
        $url5 = config('filesystems.disks.oss.domains') . "/test-other-type-2.png";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
            'change_type' => 'other-type',
            'label_md5' => $returnOrder->label_md5,
            'label_image_url' => $url5,
        ]);
        $returnOrder->label_image_url = $url5;
        $returnOrder->save();
        $this->assertStringContainsString($url5, $returnOrder->label_image_url);
    }

    /**
     * 测试 renameLabelImageUrl 方法
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testRenameLabelImageUrlSuccess()
    {
        $returnOrder = factory(ReturnOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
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
            $mock->shouldReceive('getLabelInfoForMd5')->andReturn($labelInfo);
        });
        $this->setPrivateValue($returnOrder, 'api', $shippingChannel);

        // 获取 label
        // 构造 label_md5 信息并保存
        $labelInfo = $returnOrder->getLabelInfoForMd5();
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $returnOrder->orderId);

        // 测试 renameLabelImageUrl 方法
        $originUrl = Helper::uploadOss(base_path('tests/Unit/testFile.png'), 'tests/Unit/testFile.png');
        $res = $returnOrder->renameLabelImageUrl($originUrl);

        // 检查是否包含 labelMd5Suffix
        $this->assertStringContainsString($labelMd5Suffix, $res);

        // 删重新命名后的文件
        Helper::deleteOssFile($res);

        $this->assertDatabaseHas('label_change_logs', [
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
            'change_type' => 'getlabel',
            'label_md5' => $returnOrder->label_md5,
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
        $returnOrder = factory(ReturnOrder::class)->create([
            'shipping_channel_key' => 'PAC_SS',
            'tracking_no' => '12345678901234567890123456789012',
        ]);

        $labelInfo = $returnOrder->getLabelInfoForMd5();
        $this->assertContains('12345678901234567890123456789012', $labelInfo);
    }
}
