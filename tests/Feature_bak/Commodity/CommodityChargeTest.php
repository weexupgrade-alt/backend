<?php

namespace Tests\Feature\Commodity;

use App\Commodity;
use App\Models\UserPanel\User;
use App\WarehouseEntry;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Faker\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\ZiptoTestCase;

/**
 * 小包计费测试
 */
class CommodityChargeTest extends ZiptoTestCase
{
    use RefreshDatabase;

    /**
     * 测试创建头程
     */
    public function testCreateEntry()
    {
        $this->withoutExceptionHandling();
    }
}
