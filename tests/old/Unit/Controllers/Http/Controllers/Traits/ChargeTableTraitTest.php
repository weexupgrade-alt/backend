<?php

namespace Http\Controllers\Traits;

use App\Exceptions\LogicException;
use App\Traits\ChargeTable;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\TestCase;

class ChargeTableTraitTest extends TestCase
{
    use WithFaker;
    use ChargeTable;

    /**
     * 当不覆盖getChargeTable时，返回空
     */
    public function testGetChargeTable()
    {
        $this->assertEquals($this->getChargeTable(), []);
    }
    /**
     * 当不覆盖getDefaultChargeItems时，返回空
     */
    public function testGetDefaultChargeItems()
    {
        $this->assertEquals($this->getDefaultChargeItems(), []);
    }
    /**
     * 获取不到对应项目时，抛异常
     */
    public function testGetChargeItem()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('获取项目invalid_name失败');
        $this->getChargeItem('invalid_name');
    }
}
