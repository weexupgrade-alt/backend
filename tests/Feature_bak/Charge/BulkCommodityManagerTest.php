<?php

namespace Tests\Feature\Charge;

use App\Warehouse;
use Tests\TestCase;
use App\Exceptions\ChargeException;
use App\BulkCommodity;
use App\Services\Charge\Manager\BulkCommodityManager;

class BulkCommodityManagerTest extends TestCase
{
    public function factoryWithoutObservers($class, $name = 'default')
    {
        $class::flushEventListeners();
        return factory($class, $name);
    }

    public function testBulkCommodityManager()
    {
        //伪造一个错误的长宽高
        $BulkCommodity = factory(BulkCommodity::class)->make(
            [
                'length' => 1,
                'width' => 2,
                'height' => 3,
            ]
        );
        $BulkCommodity->currency = Warehouse::CURRENCY_USD;
        // 大宗商品计费
        $BulkCommodityManager = new BulkCommodityManager($BulkCommodity);

        // 捕获异常
        $this->expectException(ChargeException::class);
        $this->expectExceptionMessage("计费失败，长：1，宽：2，高：3，未对应最长边，次长边，最短边");
        $BulkCommodityManager->doCharge();
    }
}
