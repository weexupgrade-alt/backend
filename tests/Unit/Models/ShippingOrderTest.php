<?php

namespace Tests\Unit\Helpers;

use Tests\TestCase;
use App\ShippingOrder;
use App\Commodity;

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
    public function it_should_return_origin_dimensions()
    {

        $fakeInfo = [
            'user_id'=>80000,
            'length'=> 3,
            'width'=>2,
            'height'=>1,
        ];

        //伪造商品，但不入库 使用make而不是create
        $commodity = factory(Commodity::class)->make($fakeInfo);

        //构建计算尺寸所用items结构
        $items = array();
        $items[] = (object) [
            'commodity' => $commodity,
            'count' => 1
        ];
        
        //计算商品的尺寸
        $dimensions = ShippingOrder::getDimensions($items);
        
        //由于商品数量为1,应该返回原始尺寸
        $this->assertEquals(['length'=>3,'width'=>2,'height'=>1],$dimensions);
        
    }

     /**
     * 测试多个商品的尺寸
     * 应该返回商品堆叠摆放后的新尺寸
     * @test
     * @group Unit/Models
     * @return void
     */
    public function it_should_return_new_dimensions()
    {
        $fakeInfo = [
            'user_id'=>80000,
            'length'=> 3,
            'width'=>2,
            'height'=>1,
        ];

        $commodity = factory(Commodity::class)->make($fakeInfo);

        $items = array();
        $items[] = (object) [
            'commodity' => $commodity,
            'count' => 4
        ];
        
        $dimensions = ShippingOrder::getDimensions($items);

        //高度经过4次累加，变为4, 此时高度成为最长边
        //重新排序后，长宽高分别是 4 3 2 

        $this->assertEquals(['length'=>4,'width'=>3,'height'=>2],$dimensions);
        
    }

    /**
     * 测试多种商品的尺寸计算
     * 应该返回多个商品混合以后的尺寸
     * @test
     * @group Unit/Models
     * @return void
     */
    public function it_should_return_mixed_dimensions()
    {

        //伪造商品信息
        $fakeInfo = [
            'user_id'=>80000,
            'length'=> 3,
            'width'=>2,
            'height'=>1,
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
        
        $dimensions = ShippingOrder::getDimensions($items);

        //不同种类商品混合的尺寸算法为累加所有商品的总体积
        // 1*2*3*(10+10) = 120总体积
        // 除以最长边 10 余数为 12
        // 计算余数12的平方根 得 3.46
        // 对平方根向上取整 得 4
        // 结果应该为 长10 宽4 高4

        $this->assertEquals(['length'=>10,'width'=>4,'height'=>4],$dimensions);
        
    }
   
}
