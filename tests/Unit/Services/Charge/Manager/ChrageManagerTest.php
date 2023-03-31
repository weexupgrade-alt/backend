<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Services\Charge\Manager\ChargeManager;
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
        $this->expectDeprecationMessage('费用:CHARGE_NAME_SHIPPINGxx-未定义');
        ChargeManager::getChargeName('CHARGE_NAME_SHIPPINGxx');
    }
}
