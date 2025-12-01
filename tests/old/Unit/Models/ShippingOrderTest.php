<?php

namespace Tests\old\Unit\Helpers;

use App\Commodity;
use App\OrderItem;
use App\ReturnOrder;
use App\ShippingOrder;
use stdClass;
use Tests\old\TestCase;

/**
 *
 * 新的尺寸计算方法单元测试
 *
 */

class ShippingOrderTest extends TestCase
{
    /**
     * 计算一个商品的长宽高
     * 应该返回商品本身的长宽高
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testReturnOriginDimensions()
    {

        $fakeInfo = [
            'user_id' => 80000,
            'length' => 3,
            'width' => 2,
            'height' => 1,
        ];

        //伪造商品，但不入库 使用make而不是create
        $commodity = factory(Commodity::class)->make($fakeInfo);

        //构建计算尺寸所用items结构
        $items = array();
        $items[] = (object) [
            'commodity' => $commodity,
            'count' => 1
        ];

        $stdClass = new stdClass();
        $stdClass->items = $items;
        $stdClass->id = 1;
        //计算商品的尺寸
        $dimensions = ShippingOrder::getDimensions($stdClass);

        //由于商品数量为1,应该返回原始尺寸
        $this->assertEquals(['length' => 3,'width' => 2,'height' => 1], $dimensions);
    }

     /**
     * 测试单个商品的尺寸
     * 应该返回校正新尺寸
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testSingleCommodityDimensions()
    {
        $fakeInfo = [
            'user_id' => 80000,
            'length' => 3,
            'width' => 2,
            'height' => 1,
        ];

        $commodity = factory(Commodity::class)->make($fakeInfo);

        $items = array();
        $items[] = (object) [
            'commodity' => $commodity,
            'count' => 4
        ];
        $stdClass = new stdClass();
        $stdClass->items = $items;
        $stdClass->id = 1;
        $dimensions = ShippingOrder::getDimensions($stdClass);

        //高度经过4次累加，变为4, 此时高度成为最长边
        //重新排序后，长宽高分别是 4 3 2

        $this->assertEquals(['length' => 4,'width' => 3,'height' => 2], $dimensions);
    }

    /**
     * 测试多种商品的尺寸计算
     * 应该返回多个商品混合以后的尺寸
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testMultiCommodityDimensions()
    {

        //伪造商品信息
        $fakeInfo = [
            'user_id' => 80000,
            'length' => 3,
            'width' => 2,
            'height' => 1,
        ];

        $commodity = factory(Commodity::class)->make($fakeInfo);

        $commodity2 = factory(Commodity::class)->make($fakeInfo);

        $items = array();
        $items[] = (object) [
            'commodity' => $commodity,
            'count' => 10
        ];
        $items[] = (object) [
            'commodity' => $commodity2,
            'count' => 10
        ];
        $stdClass = new stdClass();
        $stdClass->items = $items;
        $stdClass->id = 1;
        $dimensions = ShippingOrder::getDimensions($stdClass);

        //不同种类商品混合的尺寸算法为累加所有商品的总体积
        // 1*2*3*(10+10) = 120总体积
        // 除以最长边 10 余数为 12
        // 计算余数12的平方根 得 3.46
        // 对平方根向上取整 得 4
        // 结果应该为 长10 宽4 高4

        $this->assertEquals(['length' => 10,'width' => 4,'height' => 4], $dimensions);
    }

     /**
     * 测试多种商品的尺寸计算
     * 应该返回多个商品混合以后的尺寸
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testException()
    {

        $this->expectExceptionMessage('Dimensions correction failed, Model: stdClass, ID: 1');
        $stdClass = new stdClass();
        $stdClass->id = 1;
        ShippingOrder::getDimensions($stdClass);
    }

     /**
     * 测试属性校正
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testAttribute()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $returnOrder = factory(ReturnOrder::class)->create([]);
        $commodity = factory(Commodity::class)->create([
            'length' => 1.1,
            'width' => 2.2,
            'height' => 3.3
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $this->assertEquals(4.0, $returnOrder->length);
        $this->assertEquals(3.0, $returnOrder->width);
        $this->assertEquals(2.0, $returnOrder->height);
    }
}
