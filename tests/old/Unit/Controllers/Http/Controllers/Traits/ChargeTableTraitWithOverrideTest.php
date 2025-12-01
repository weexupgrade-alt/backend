<?php

namespace Http\Controllers\Traits;

use App\Exceptions\LogicException;
use App\Traits\ChargeTable;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\TestCase;

class ChargeTableTraitWithOverrideTest extends TestCase
{
    use WithFaker;
    use ChargeTable;

    public function getDefaultChargeItems()
    {
        return config('truck_delivery_charge');
    }
    /**
     * 获取不到对应项目时，抛异常
     */
    public function testCheckAndMergeItem()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('未找到费用项目: invalid_name');
        $this->checkAndMergeItem([
            'name' => 'invalid_name'
        ]);
    }
    /**
     * 传入的项目不包含总价，抛异常
     */
    public function testCheckAndMergeItemWithNullFinalPrice()
    {
        $item = $this->faker->randomElement($this->getDefaultChargeItems());
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("扣费项目: {$item['chinese_name']}未填写总价");
        unset($item['final_price']);
        $this->checkAndMergeItem($item);
    }
    /**
     * 传入的项目数量为负，抛异常
     */
    public function testCheckAndMergeItemWithInvalidAmount()
    {
        $item = $this->faker->randomElement($this->getDefaultChargeItems());
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("扣费项目: {$item['chinese_name']}数量填写错误");
        $item['amount'] = $this->faker->numberBetween(-100, -1);
        $this->checkAndMergeItem($item);
    }
    /**
     * 传入的项目总价为负，抛异常
     */
    public function testCheckAndMergeItemWithInvalidFinalPrice()
    {
        $item = $this->faker->randomElement($this->getDefaultChargeItems());
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("扣费项目: {$item['chinese_name']}总价填写错误");
        $item['final_price'] = $this->faker->numberBetween(-100, -1);
        $this->checkAndMergeItem($item);
    }
    /**
     * 传入的项目总价≠单价*数量，抛异常
     */
    public function testCheckAndMergeItemWithMalformedFinalPrice()
    {
        $item = null;
        foreach ($this->getDefaultChargeItems() as $defaults) {
            if ($defaults['price'] > 0) {
                $item = $defaults;
                break;
            }
        }
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("扣费项目: {$item['chinese_name']}计费错误");
        $item['amount'] = $this->faker->numberBetween(10, 100);
        $item['final_price'] = $this->faker->numberBetween(1, 100);
        $this->checkAndMergeItem($item);
    }
}
