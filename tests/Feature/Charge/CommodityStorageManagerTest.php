<?php

namespace Tests\Feature\Charge;
use Tests\TestCase;
use App\Exceptions\ChargeException;
use App\Commodity;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\WarehousesStorageCommodity;

class CommodityStorageManagerTest extends TestCase
{
    
    
    public function testCommodityStorageManager(){
        //伪造一个错误的长宽高
        $Commodity = factory(Commodity::class)->make(
            [
                'length' => 1,
                'width' => 2,
                'height' => 3,
            ]
        );
        // 小包仓储
        $WarehousesStorageCommodity = factory(WarehousesStorageCommodity::class)->make();
        $WarehousesStorageCommodity->commodity = $Commodity;

        // 小包仓储计费
        $CommodityStorageManager = new CommodityStorageManager($WarehousesStorageCommodity);
        
        // 捕获异常
        $this->expectException(ChargeException::class);
        $this->expectExceptionMessage("计费失败，长：1，宽：2，高：3，未对应最长边，次长边，最短边");
        $CommodityStorageManager->doCharge();
    }
}