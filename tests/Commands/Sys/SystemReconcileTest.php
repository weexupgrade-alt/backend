<?php

namespace Tests\Commands\Sys;

use App\BulkOutboundOrder;
use App\ChargeDetail;
use App\Console\Commands\Sys\SystemReconcile;
use App\OutboundOrder;
use App\ReturnOrder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SystemReconcileTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 测试检查原始订单流水是否有问题
     * @test
     * @return void
     */
    public function testCheckChargeDetail()
    {
        // mock user_panel service 数据
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $func = function ($testData) {
            foreach ($testData as $class => $item) {
                $query = ChargeDetail::query()->where('chargeable_type', $class)
                    ->where('chargeable_id', $item->id);

                if (isset($item->user_id)) {
                    $query->where('user_id', $item->user_id);
                }

                $count = $query->count();

                if ($count == 0) {
                    /**
                     * 如果记录不存在这里要拿出来为什么记录不存在, 由于price_table 里面是个数组，所有暂时有不合理的地方都给出提示
                     * 暂时有两种可能不存在，
                     * 1，base金额为0，那么订单总体金额为0所以没流水
                     * 2. base 不为 0， price 最终计算结果为 0，那么可能是折扣的问题 折扣为0 的话，不管怎么计算都是0
                     * 如果是这两种之外的话，就比较危险需要手动排查下，进到这里面来，总要抛出去一个问题，不可能没问题
                     */
                    if(empty($item->price_table)){
                        return '原始订单price_table 记录不存在';
                    }
                    foreach($item->price_table['items'] as $priceItem){
                        $price = floatval($priceItem['price']);
                        if($price > 0) {  // 严重错误，price_table 里面计的有费用 流水表里面却没有。
                            return '费用：存在，却没有流水记录，严重！！！';
                        } else {
                            // 查看基础费用是否未0
                            if(floatval($priceItem['base']) == 0) {
                                return '费用：基础金额为0';
                            }
                            // 如果不是基础费用问题的话，查看折扣是否未0
                            if(!is_null($priceItem['operation']['discount']['value']) && floatval($priceItem['operation']['discount']['value']) == 0) {
                                return '费用：折扣为0';
                            }
                        }
                    }
                    return '费用：未知错误';
                }
            }
            return false;
        };

        // 填充数据
        $testData = [
            ReturnOrder::class => factory(ReturnOrder::class)->create([
                'state' => ReturnOrder::STATE_FINISHED,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":14.81},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.8}],"sum":15.61}')
            ]),
            OutboundOrder::class => factory(OutboundOrder::class)->create([
                'state' => OutboundOrder::STATE_FINISHED,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":14.81},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.8}],"sum":15.61}')
            ]),
            BulkOutboundOrder::class => factory(BulkOutboundOrder::class)->create([
                'state' => BulkOutboundOrder::STATE_FINISHED,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":14.81},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.8}],"sum":15.61}')
            ]),
        ];

        $retData = $func($testData);
        $this->assertEquals('费用：存在，却没有流水记录，严重！！！', $retData);

    }
}
