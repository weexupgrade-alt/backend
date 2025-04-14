<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Services\Business\Charge\Manager\ChargeManager;
use App\ShippingOrder;
use Mockery;
use Tests\Unit\Services\UserPanelServiceTest;

class ChrageManagerTest extends UserPanelServiceTest
{
    /**
     * 通过 key 获取费用名目的中文名称-成功
     * @test
     * @group Unit/Services
     */
    public function testGetChargeNameSuccess()
    {
        $this->testGetChargeNames();
        $res = ChargeManager::getChargeName('CHARGE_NAME_SHIPPING');
        $this->assertEquals('运费', $res);
    }

    /**
     * 通过 key 获取费用名目的中文名称-失败
     * @test
     * @group Unit/Services
     */
    public function testGetChargeNameFail()
    {
        $this->testGetChargeNames();
        $this->expectExceptionMessage('费用:CHARGE_NAME_SHIPPINGxx-未定义');
        ChargeManager::getChargeName('CHARGE_NAME_SHIPPINGxx');
    }


    /**
     * 支持的费用名目列表
     * @test
     * @group Unit/Services
     */
    public function testSupportChargeNamesSuccess()
    {
        $this->testGetChargeNames();
        $res = ChargeManager::supportChargeNames();
        $this->assertEquals(
            [
                '运费',
                '处理费',
                '包材费',
                '服务费',
                '燃油费',
                '换标费',
                '滞纳金',
                '品类费',
                '仓储费',
                '弃置费',
                '拍照费',
                '自提费',
                '清点费',
                '优先入库费',
                '优先出库费',
                '延迟处理费',
                '卸柜费',
                '当场卸柜费',
                '卸柜箱数附加费',
                '卸柜SKU附加费',
            ],
            $res
        );
    }

    /**
     * 之前通过常量获取的费用名目名称是否与用户面板获取的一致
     * @test
     * @group Unit/Services
     */
    public function testIsAllChargeNamesMatchedConstBefore()
    {
        $this->testGetChargeNames();
        $res = [
            ChargeManager::getChargeName('CHARGE_NAME_SHIPPING'),
            ChargeManager::getChargeName('CHARGE_NAME_SHIPPING_ADDITIONAL'),
            ChargeManager::getChargeName('CHARGE_NAME_SIGCON'),
            ChargeManager::getChargeName('CHARGE_NAME_HANDLE'),
            ChargeManager::getChargeName('CHARGE_NAME_PACKING'),
            ChargeManager::getChargeName('CHARGE_NAME_SERVICE'),
            ChargeManager::getChargeName('CHARGE_NAME_FUEL'),
            ChargeManager::getChargeName('CHARGE_NAME_CHANGE_BARCODE'),
            ChargeManager::getChargeName('CHARGE_NAME_LATE_PAYMENT'),
            ChargeManager::getChargeName('CHARGE_NAME_CATEGORY'),
            ChargeManager::getChargeName('CHARGE_NAME_STORAGE'),
            ChargeManager::getChargeName('CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL'),
            ChargeManager::getChargeName('CHARGE_NAME_DISCARD'),
            ChargeManager::getChargeName('CHARGE_NAME_TAKE_PHOTO'),
            ChargeManager::getChargeName('CHARGE_NAME_PICKUP_SELF'),
            ChargeManager::getChargeName('CHARGE_NAME_CHECK'),
            ChargeManager::getChargeName('CHARGE_NAME_INBOUND_FIRST'),
            ChargeManager::getChargeName('CHARGE_NAME_OUTBOUND_FIRST'),
            ChargeManager::getChargeName('CHARGE_NAME_HANDLE_TIMEOUT'),
            ChargeManager::getChargeName('CHARGE_NAME_UNLOADING'),
            ChargeManager::getChargeName('CHARGE_NAME_LIVE_UNLOADING'),
            ChargeManager::getChargeName('CHARGE_NAME_UNLOADING_BOXES'),
            ChargeManager::getChargeName('CHARGE_NAME_UNLOADING_SKUS'),
            ChargeManager::getChargeName('CHARGE_NAME_RESIDENCE'),
            ChargeManager::getChargeName('CHARGE_NAME_OVER_LONG'),
            ChargeManager::getChargeName('CHARGE_NAME_OVER_WEIGHT'),
            ChargeManager::getChargeName('CHARGE_NAME_OVER_LARGE'),
            ChargeManager::getChargeName('CHARGE_NAME_ADDRESS_REMOTE'),
            ChargeManager::getChargeName('CHARGE_NAME_OVER_CHANNEL'),
            ChargeManager::getChargeName('CHARGE_NAME_ABNORMITY'),
            ChargeManager::getChargeName('CHARGE_NAME_DANGER'),
            ChargeManager::getChargeName('CHARGE_NAME_BUSY_SEASON'),
            ChargeManager::getChargeName('CHARGE_NAME_REFUSE_BACK'),
            ChargeManager::getChargeName('CHARGE_NAME_RETURN_BACK'),
            ChargeManager::getChargeName('CHARGE_NAME_ADDRESS_CHARGE'),
            ChargeManager::getChargeName('CHARGE_NAME_CALSUR'),
        ];

        $this->assertEquals(
            [
                '运费',
                '运费附加费',
                '签收费',
                '处理费',
                '包材费',
                '服务费',
                '燃油费',
                '换标费',
                '滞纳金',
                '品类费',
                '仓储费',
                '仓储旺季附加费',
                '弃置费',
                '拍照费',
                '自提费',
                '清点费',
                '优先入库费',
                '优先出库费',
                '延迟处理费',
                '卸柜费',
                '当场卸柜费',
                '卸柜箱数附加费',
                '卸柜SKU附加费',
                '住宅地址附加费',
                '超长附加费',
                '超重附加费',
                '超大件附加费',
                '偏远地址附加费',
                '超渠道附加费',
                '异形附加费',
                '危险品附加费',
                '旺季附加费',
                '拒收/召回费',
                '无法派送退回费',
                '地址校验更改费',
                '加州地区附加费',
            ],
            $res
        );
    }

    /**
     * 测试获取默认旺季附加费名目
     * @test
     * @group Unit/Services
     */
    public function testGetBusySeasonPriceDefault()
    {
        $shippingOrder = Mockery::mock(ShippingOrder::class)->makePartial();
        $manager = new ChargeManager($shippingOrder);
        $this->expectExceptionMessage("getBusySeasonPrice large 渠道不存在");
        $manager->getBusySeasonPrice('large');
        $this->expectExceptionMessage("getBusySeasonPrice large 渠道不存在");
        $manager->getBusySeasonPrice('long_weight');
    }

    /**
     * 测试获取Meta数据
     * @test
     * @group Unit/Services
     */
    public function testGetMetaByKey()
    {
        $shippingOrder = Mockery::mock(ShippingOrder::class)->makePartial();
        $manager = new ChargeManager($shippingOrder);
        $this->expectExceptionMessage("App\Services\Business\Charge\Manager\ChargeManager在Meta中没有找到key：nonexist");
        $manager->getMetaWithKey('nonexist');
        $manager->setMeta(['nullvalue' => null]);
        $this->expectExceptionMessage("App\Services\Business\Charge\Manager\ChargeManager在Meta中没有找到key：nullvalue");
        $manager->getMetaWithKey('nullvalue');
        $manager->setMeta(['falsevalue' => false]);
        $this->assertFalse($manager->getMetaWithKey('falusevalue'));
        $manager->setMeta(['zerovalue' => 0]);
        $this->assertEquals(0, $manager->getMetaWithKey('zerovalue'));
    }

    /**
     * @group testGetChargeManagerBusyTimeConfig
     * @return void
     */
    public function testGetChargeManagerBusyTimeConfig()
    {
        $shippingOrder = Mockery::mock(ShippingOrder::class)->makePartial();
        $manager = new ChargeManager($shippingOrder);
        $busyTime = $this->invokePrivateMethod($manager, 'getChargeManagerBusyTimeConfig');
        $this->assertEquals(config('charge_manager.busyTime'), $busyTime);
    }
}
