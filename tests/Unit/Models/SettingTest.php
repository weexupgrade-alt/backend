<?php

namespace Tests\Unit\Models;

use App\Setting;
use App\WarehouseStorageBox;
use Tests\Unit\UnitTestCase;

class SettingTest extends UnitTestCase
{
    /**
     * @group SettingTest-testSingleton
     * @return void
     */
    public function testSingleton()
    {
        $key = 'shipping-channel-config-ZIPTO_EXP';
        $setting = factory(Setting::class)->create([
            'key' => $key
        ]);
        $singletonSetting = Setting::singleton($key);
        $this->assertEquals($singletonSetting->value, $singletonSetting->value);
        $getSetting = Setting::get($key);
        $this->assertEquals($setting->value, $getSetting);
        $getNotSetting = Setting::get($key . 'abc');
        $this->assertNull($getNotSetting);
        //重新再次查询，结果不变
        $singletonSetting = Setting::singleton($key);
        $this->assertEquals($singletonSetting->value, $singletonSetting->value);
    }
}
