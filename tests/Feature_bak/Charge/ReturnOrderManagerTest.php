<?php

namespace Tests\Feature\Charge;
use Tests\TestCase;
use App\Exceptions\ChargeException;
use App\Commodity;
use App\OrderItem;
use App\ReturnOrder;
use App\OrderAddress;
use App\Services\Charge\Manager\ReturnOrderManager;


class ReturnOrderManagerTest extends TestCase
{
    
    public function testReturnOrderManager(){
        
        $commodity = factory(Commodity::class)->create(
        );
        //伪造一个错误的长宽高
        $commodity->length = 1;
        $commodity->width = 2;
        $commodity->height = 3;
        //不会触发观察者
        $commodity->saveQuietly();

        $orderItem = factory(OrderItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        
        // 发货地址
        $orderAddress = factory(OrderAddress::class)->create([
            'orderable_id' => $orderItem->id,
            'country' =>'US',
        ]);
        // 退仓订单
        $returnOrder = factory(ReturnOrder::class)->create();
        $returnOrder->items()->save($orderItem);
        $returnOrder->shipFrom = $orderAddress;
        
        
        // 退仓订单计费
        $ReturnOrderManager = new ReturnOrderManager($returnOrder);
        
        // 捕获异常
        $this->expectException(ChargeException::class);
        $this->expectExceptionMessage("计费失败，长：1.00，宽：2.00，高：3.00，未对应最长边，次长边，最短边");
        $ReturnOrderManager->doCharge();
    }
}