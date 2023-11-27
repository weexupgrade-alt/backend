<?php

namespace Tests\Unit\Models;

use App\ShippingChannel;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\FeatureTestCase;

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

        $zone = $channel->getZoneOfPostalCode('00602', $warehouse_id);
        $this->assertEquals('45', $zone);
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
}
