<?php

namespace Ones\Currency;

use App\PackingMaterial;
use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class InitCadPackingMaterialsTest extends TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    /**
     * @group test-init-cad-packing-fail
     * @return void
     */
    public function testInitCadPacking()
    {
        $this->artisan('ones:init-cad-packing-materials');

        // 确认包材是否创建完成
        $packingMaterials = PackingMaterial::query()->where('name', 'M塑封袋')->where('currency', Warehouse::CURRENCY_CAD)->first();
        $this->assertNotEmpty($packingMaterials);
        $packingMaterials = PackingMaterial::query()->where('name', 'M泡沫袋')->where('currency', Warehouse::CURRENCY_CAD)->first();
        $this->assertNotEmpty($packingMaterials);
        $packingMaterials = PackingMaterial::query()->where('name', 'S包装箱')->where('currency', Warehouse::CURRENCY_CAD)->first();
        $this->assertNotEmpty($packingMaterials);
        $packingMaterials = PackingMaterial::query()->where('name', 'M包装箱')->where('currency', Warehouse::CURRENCY_CAD)->first();
        $this->assertNotEmpty($packingMaterials);
        $packingMaterials = PackingMaterial::query()->where('name', 'L包装箱')->where('currency', Warehouse::CURRENCY_CAD)->first();
        $this->assertNotEmpty($packingMaterials);
        $packingMaterials = PackingMaterial::query()->where('name', '自定义')->where('currency', Warehouse::CURRENCY_CAD)->first();
        $this->assertNotEmpty($packingMaterials);
    }
}
