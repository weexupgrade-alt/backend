<?php

namespace Tests\old\Unit\Models;

use App\Commodity;
use App\Exceptions\LogicException;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\PackingMaterial;
use App\ShippingChannel;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Tests\old\FeatureTestCase;

class ShippingChannelTest extends FeatureTestCase
{
    use RefreshDatabase;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->user_id = 80000;
        $this->warehouse_id = 1;
    }

    /**
     * 测试 UPS_GRD 渠道 3号仓库通过邮编获取对应区域
     */
    public function testGetZoneOfPostalCodeUpsGrd3()
    {
        $warehouse_id = 3;
        factory(Warehouse::class)->create([
            'id' => $warehouse_id
        ]);
        // 文件地址: config/shipping/zone_tables/ups_ground3.csv
        $channel = ShippingChannel::get('UPS_GRD', $this->user_id, $warehouse_id, true);

        $zone = $channel->getZoneOfPostalCode('99574', $warehouse_id);
        $this->assertEquals('46', $zone);
        $zone = $channel->getZoneOfPostalCode('96809', $warehouse_id);
        $this->assertEquals('44', $zone);
    }
    /**
     * 测试 DHL_EC_EXP 渠道 1号仓库通过邮编获取对应区域
     */
    public function testGetZoneOfPostalCodeDhlEc1()
    {
        // 文件地址: config/shipping/zone_tables/dhl_ec_zone1.csv
        $channel = ShippingChannel::get('DHL_EC_EXP', $this->user_id, $this->warehouse_id, true);
        $zone = $channel->getZoneOfPostalCode('00610', $this->warehouse_id);
        $this->assertEquals('9', $zone);
    }
    /**
     * 测试 DHL_EC_MAX 渠道 1号仓库通过邮编获取对应区域
     */
    public function testGetZoneOfPostalCodeDhlEcMax1()
    {
        // 文件地址: config/shipping/zone_tables/dhl_ec_zone1.csv
        $channel = ShippingChannel::get('DHL_EC_MAX', $this->user_id, $this->warehouse_id, true);
        $zone = $channel->getZoneOfPostalCode('27603-2643', $this->warehouse_id);
        $this->assertEquals('5', $zone);
    }
    /**
     * 测试 ZIPTO_EXP 渠道 1号仓库通过邮编获取对应区域
     */
    public function testGetZoneOfPostalCodeZiptoExp1()
    {
        // 文件地址: config/shipping/zone_tables/osm_zone1.csv
        $channel = ShippingChannel::get('ZIPTO_EXP', $this->user_id, $this->warehouse_id, true);
        $zone = $channel->getZoneOfPostalCode('01970', $this->warehouse_id);
        $this->assertEquals('5', $zone);
        $zone = $channel->getZoneOfPostalCode('14221-5614', $this->warehouse_id);
        $this->assertEquals('4', $zone);
    }
    /**
     * 测试 USPS_PM 渠道 8号仓库通过邮编获取对应区域
     */
    public function testGetZoneOfPostalCodeUspsPm8()
    {
        $warehouse_id = 8;
        factory(Warehouse::class)->create([
            'id' => $warehouse_id
        ]);
        // 文件地址: config/shipping/zone_tables/usps_zone8.csv
        $channel = ShippingChannel::get('USPS_PM', $this->user_id, $warehouse_id, true);
        $zone = $channel->getZoneOfPostalCode('96743-7330', $warehouse_id);
        $this->assertEquals('46', $zone);
    }
    /**
     * 测试 POST_CAD_GRD 渠道 1号仓库通过邮编获取对应区域
     */
    public function testGetZoneOfPostalCodeUpsCadGrd1()
    {
        // 文件地址: config/shipping/zone_tables/post_cad_ground1.csv
        $channel = ShippingChannel::get('POST_CAD', $this->user_id, $this->warehouse_id, true);
        $zone = $channel->getZoneOfPostalCode('A0AA0A', $this->warehouse_id);
        $this->assertEquals('h5', $zone);
    }

    /**
     * 测试 UNIUNI 渠道 1号仓库通过邮编获取对应区域
     * @group  testGetZoneOfPostalCodeUniUni
     * @return void
     * @throws LogicException
     */
    public function testGetZoneOfPostalCodeUniUni()
    {
        // 文件地址: config/shipping/zone_tables/uniuni_zone1.csv
        $channel = ShippingChannel::get('UNIUNI', $this->user_id, $this->warehouse_id, true);
        $zone = $channel->getZoneOfPostalCode('02864', $this->warehouse_id);
        $this->assertEquals('5', $zone);
    }
    /**
     * 测试 ZIPTO_EXP 渠道 获取总体积错误
     * 方法已重构暂时模拟不到没有体积参数的情况
     */
    // public function testGetTotalVolumeOfExtraParamsFail()
    // {
    //     $channel = ShippingChannel::get('ZIPTO_EXP', $this->user_id, $this->warehouse_id, true);
    //     $params = $channel->getAttribute('api_params');
    //     $actualWeight = 1;
    //     $length = 1;
    //     $width = 1;
    //     $height = 1;
    //     $extraParams = [];
    //     $withOverResults = true;
    //     $this->expectExceptionMessage('缺少产品体积参数');
    //     call_user_func_array($params['extra_price_func'], [
    //         $actualWeight,
    //         $length,
    //         $width,
    //         $height,
    //         $extraParams,
    //         $withOverResults,
    //         null
    //     ]);
    // }
    /**
     * 测试 FedEx_GRD_LARGE 渠道 获取邮编区域错误
     */
    public function testGetShippingZoneOfExtraParamsFail()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user_id,
            'weight' => 100,
            'length' => 125,
            'width' => 1,
            'height' => 1,
        ]);

        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user_id,
            'state' => 'draft',
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'postal_code' => '9',
        ]);

        // 创建记录商品数据的表的信息
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $channel = $order->getShippingChannel();
        $this->expectExceptionMessage('缺少邮编分区参数');
        $channel->getExtraPrice($order, true);
    }
    /**
     * 测试 FedEx_GRD_LARGE 渠道 获取超大件附加费错误
     * 方法已重构暂时模拟不到 zone 不能识别的情况
     */
    // public function testGetOverLargeChargeFail()
    // {
        // $channel = ShippingChannel::get('FedEx_GRD_LARGE', $this->user_id, $this->warehouse_id, true);
        // $params = $channel->getAttribute('api_params');
        // $actualWeight = 1;
        // $length = 1;
        // $width = 1;
        // $height = 1;
        // $extraParams = ['shippingZone' => 0];
        // $withOverResults = true;
        // $this->expectExceptionMessage('获取超大附加费时未识别到邮编分区');
        // call_user_func_array($params['extra_price_func'], [
        //     $actualWeight,
        //     $length,
        //     $width,
        //     $height,
        //     $extraParams,
        //     $withOverResults,
        //     null
        // ]);
    // }
    /**
     * 测试渠道获取邮编对应区域 - 未找到地址
     */
    public function testGetZoneOfOrderWithNoAddressException()
    {
        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user_id,
            'warehouse_id' => $this->warehouse_id,
        ]);
        $channel = $order->getShippingChannel();
        try {
            $channel->getShippingZoneFromOrder($order);
            throw new Exception('should not be here');
        } catch (\Throwable $e) {
            $this->assertEquals('找不到订单地址...', $e->getMessage());
        }
        try {
            $channel->getShippingPrice($order);
            throw new Exception('should not be here');
        } catch (\Throwable $th) {
            $this->assertEquals('找不到订单地址...', $e->getMessage());
        }
    }
    /**
     * 测试渠道获取邮编对应区域 - 邮编错误
     */
    public function testGetZoneOfOrderWithWrongCodeException()
    {
        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user_id,
            'warehouse_id' => $this->warehouse_id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => get_class($order),
            'postal_code' => '999999'
        ]);
        $channel = $order->getShippingChannel();
        try {
            $channel->getShippingZoneFromOrder($order);
            throw new Exception('should not be here');
        } catch (\Throwable $e) {
            $this->assertEquals('邮编999999 不在服务区域内', $e->getMessage());
        }
        try {
            $channel->getShippingPrice($order);
            throw new Exception('should not be here');
        } catch (\Throwable $th) {
            $this->assertEquals('邮编999999 不在服务区域内', $e->getMessage());
        }
    }
    /**
     * 测试渠道获取邮编对应区域
     * @group v222
     */
    public function testGetZoneOfOrderSuccess()
    {
        // 创建订单
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user_id,
            'warehouse_id' => $this->warehouse_id,
        ]);
        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user_id,
            'warehouse_id' => $this->warehouse_id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => get_class($order1),
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => get_class($order2),
        ]);
        // order1 计算的区域
        $zone = $order1->getShippingChannel()->getShippingZoneFromOrder($order1);
        // order2 计算的区域
        $channel = $order2->getShippingChannel();
        $channel->getShippingPrice($order2);
        $chargeable = $channel->getChargeable();
        // getShippingZoneFromOrder 方法和 getShippingPrice 中计算的区域应该相同
        // 相同地址
        $this->assertEquals($order1->shipTo->postal_code, $order2->shipTo->postal_code);
        // 相同区域
        $this->assertEquals($zone, $chargeable['zone']);
    }

    /**
     * 测试订单产品和包材重量是否超过渠道限制
     */
    public function testverifyOrderShippingLimits()
    {
        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'user_id' => $this->user_id,
            'warehouse_id' => $this->warehouse_id,
            'package_type' => OutboundOrder::PACKAGE_TYPE_BOX,
            'shipping_channel_key' => 'ZIPTO_EXP'
        ]);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user_id,
            'length' => 5,
            'width' => 5,
            'height' => 1,
            'weight' => 300,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => get_class($order),
        ]);

        $shippingChannel = ShippingChannel::get(
            $order->shipping_channel_key,
            $this->user_id,
            $this->warehouse_id,
        );

        factory(PackingMaterial::class)->create([
            'weight' => 160,
            'currency' => 'USD',
            'barcode' => 'BOX_XS',
            'type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);

        factory(PackingMaterial::class)->create([
            'weight' => 15,
            'currency' => 'USD',
            'barcode' => 'PAK_PAD',
            'type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]);

        // 总重量 460g = 产品重量300g + 包材 XS纸箱 160g 大于渠道 ZIPTO_EXP 的 450g 限制
        $this->expectException(LogicException::class); // 预期抛出 LogicException 异常
        $shippingChannel->verifyOrderShippingLimits($order);

        // 改变包材类型，检测通过 总重量 315g
        $order->package_type = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $result = $shippingChannel->verifyOrderShippingLimits($order);
        $this->assertEquals('passed', $result);

        // 改变订单类型，不进行检测
        $order->order_type = OutboundOrder::TYPE_BILL_TO_THIRD;
        $result = $shippingChannel->verifyOrderShippingLimits($order);
        $this->assertEquals('skipped', $result);
    }

    /**
     * 测试是否可以转换渠道
     */
    public function testCanTransformPackageSuccess()
    {
        $channels = [
            'DHL_EC_EXP',
            'DHL_EC_EXP_PLUS',
            'ZIPTO_LTWT',
            'ZIPTO_PS',
            'ZIPTO_EXP',
            'ZIPTO_EXP_PLUS',
        ];

        foreach ($channels as $channelKey) {
            $channel = ShippingChannel::get($channelKey);
            $this->assertTrue($channel->canTransformPackage());
        }
    }

    /**
     * 测试 zipto_exp and zipto_exp_plus 按月份使用不同的偏远地区邮编表
     */
    public function testZiptoExpAndZiptoExpPlusUseRemoteZoneByMonthSuccess()
    {
        $channels = [
            'ZIPTO_EXP',
            'ZIPTO_EXP_PLUS',
        ];

        // 临时目录和原目录
        $tempDir = config_path('shipping/zone_tables/remote_extra_tmp');
        $originalDir = config_path('shipping/zone_tables/remote_extra');

        $dates = [
            // 模拟1月1日，应该返回 osm_zone_250101000000-25030719595
            ["2025-01-01", "osm_zone_250101000000-250307195959"],

            // 模拟3月15日，应该返回 osm_zone_250307-250430
            ["2025-03-15", "osm_zone_250307200000-250430235959"],

            // 模拟5月01日，对应时间段的分区表不存在，应该返回 osm_zone_250307200000-250430235959
            ["2025-05-01", "osm_zone_250307200000-250430235959"],

            // 模拟过去的时间 2024-02-29，对应时段的分区表不存在，且没有按时间格式命名的分区表，应该返回渠道配置中的分区表名称 osm_zone
            ['2024-02-29', 'osm_zone'],

            // 模拟 2025-03-07 19:59:59，应该返回 osm_zone_250101000000-25030719595
            ['2025-03-07 19:59:59', 'osm_zone_250101000000-250307195959'],

            // 模拟 2025-03-07 20:00:00，应该返回 osm_zone_250307200000-250430235959
            ['2025-03-07 20:00:00', 'osm_zone_250307200000-250430235959'],
        ];

        foreach ($channels as $channelKey) {
            $channel = ShippingChannel::get($channelKey);
            foreach ($dates as $date) {
                // 设置模拟的当前时间
                Carbon::setTestNow(Carbon::parse($date[0]));

                if ('2024-02-29' == $date[0]) {
                    // 创建临时目录
                    File::makeDirectory($tempDir, 0755, true, true);

                    $files = File::allFiles(config_path('shipping/zone_tables/remote_extra'));

                    // 过滤出以 "osm_zone_" 为前缀的文件
                    $osmZoneFiles = collect($files)->filter(function ($file) {
                        return strpos($file->getFilename(), 'osm_zone_') === 0;
                    })->map(function ($file) {
                        return $file->getFilename();
                    })->all();

                    // 移动文件到临时目录
                    foreach ($osmZoneFiles as $osmZoneFile) {
                        File::move("{$originalDir}/{$osmZoneFile}", "{$tempDir}/{$osmZoneFile}");
                    }

                    $this->assertEquals($date[1], $channel->getRemoteExtraZoneTableName());

                    // 恢复文件到原目录
                    foreach ($osmZoneFiles as $osmZoneFile) {
                        File::move("{$tempDir}/{$osmZoneFile}", "{$originalDir}/{$osmZoneFile}");
                    }

                    // 删除临时目录
                    File::deleteDirectory($tempDir);
                } else {
                    $this->assertEquals($date[1], $channel->getRemoteExtraZoneTableName());
                }
            }
        }
    }
}
