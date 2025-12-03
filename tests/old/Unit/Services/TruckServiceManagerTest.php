<?php

namespace Tests\old\Unit\Services;

use App\Exceptions\LogicException;
use App\Services\Business\Charge\Manager\TruckServiceManager;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\TestCase;

class TruckServiceManagerTest extends TestCase
{
    use WithFaker;

    /**
     * 当不覆盖getChargeTable时，返回空
     * @group Unit/Services
     */
    public function testChargeTable()
    {
        $manager = new TruckServiceManager([]);
        $this->assertEquals([], $manager->getChargeTable());
    }
    /**
     * 转换ChargeTableItem 为 ChargeItem时，如不包含 chinese_name 或 final_price,抛异常
     * @group Unit/Services
     */
    public function testTableItemToChargeItemWithNullItem()
    {
        $manager = new TruckServiceManager([]);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("传入的扣费项目有误");
        $manager->tableItemToChargeItem([]);
    }
    /**
     * 转换ChargeTableItem 为 ChargeItem时，如不包含 chinese_name 或 final_price,抛异常
     * @group Unit/Services
     */
    public function testTableItemToChargeItemWithNullChineseName()
    {
        $manager = new TruckServiceManager([]);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("传入的扣费项目有误");
        $manager->tableItemToChargeItem([
            'final_price' => $this->faker->numberBetween(1, 100)
        ]);
    }
    /**
     * 转换ChargeTableItem 为 ChargeItem时，如不包含 chinese_name 或 final_price,抛异常
     * @group Unit/Services
     */
    public function testTableItemToChargeItemWithNullFinalPrice()
    {
        $manager = new TruckServiceManager([]);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("传入的扣费项目有误");
        $manager->tableItemToChargeItem([
            'chinese_name' => '中文名'
        ]);
    }
    /**
     * converName 转换超重费名称
     * @group Unit/Services
     */
    public function testConvertName()
    {
        $manager = new TruckServiceManager([]);
        $name = $manager->convertName($this->faker->randomElement([
             '卡车/超重(38,000-40,000lb)',
             '卡车/超重(40,000-42,000lb)',
             '卡车/超重(42,000-44,000lb)',
             '卡车/超重(44,000-48,000lb)',
             '卡车/超重(42,000-46,000lb)',
             '卡车/超重(46,000-48,000lb)',
        ]));
        $this->assertEquals('卡车/超重费', $name);
    }
}
