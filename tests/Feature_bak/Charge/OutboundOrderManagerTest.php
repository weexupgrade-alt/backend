<?php

namespace Tests\Feature\Charge;
use Tests\TestCase;
use App\Exceptions\ChargeException;
use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\OrderAddress;
use App\Services\Charge\Manager\OutboundOrderManager;


class OutboundOrderManagerTest extends TestCase
{
    
    public function testOutboundOrderManager(){
        
        $commodity = factory(Commodity::class)->create(
        );

        // 伪造一个错误的长宽高
        // $commodity->length = 1;
        // $commodity->width = 2;
        // $commodity->height = 3;
        // //saveQuietly 不会触发观察者
        // $commodity->saveQuietly();

        $orderItem = factory(OrderItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        
        // 发货地址
        $orderAddress = factory(OrderAddress::class)->create([
            'orderable_id' => $orderItem->id,
            'country' =>'US',
        ]);
        // 出库订单
        $outboundOrder = factory(OutboundOrder::class)->create();
        $outboundOrder->items()->save($orderItem);
        $outboundOrder->shipFrom = $orderAddress;

        // 伪造一个错误的实际长宽高
        $outboundOrder->actual_length = 1;
        $outboundOrder->actual_width = 2;
        $outboundOrder->actual_height = 3;
        
        
        // 出库单计费
        $outboundOrderManager = new OutboundOrderManager($outboundOrder);
        
        // 捕获异常
        $this->expectException(ChargeException::class);
        $this->expectExceptionMessage("计费失败，长：1，宽：2，高：3，未对应最长边，次长边，最短边");
        $outboundOrderManager->doCharge();
    }
}