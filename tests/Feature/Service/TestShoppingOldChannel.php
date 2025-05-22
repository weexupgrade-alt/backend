<?php

namespace Tests\Feature\Service;

use App\ShippingChannel;
use App\ShippingOldChannel;
use Tests\FeatureTestCase;

class TestShoppingOldChannel extends FeatureTestCase
{
    /**
     * 测试旧渠道的 UNIUNI volumeAvailable 方法
     */
    public function testVolumeAvailable()
    {
        // 实例化 UNIUNI 渠道抽象子类
        $shippingOld =   (new ShippingChannel())->get("UNIUNI");
        dd($shippingOld);
    }
}
