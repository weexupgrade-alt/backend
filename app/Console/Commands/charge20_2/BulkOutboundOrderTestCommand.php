<?php

namespace App\Console\Commands\Charge20_2;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 大宗出测试脚本
 */
class BulkOutboundOrderTestCommand extends Command
{
    protected $signature = 'test_2:3-bulk-outbound-order';

    protected $description = '测试大宗出库单';

    public function handle()
    {
        //获取测试大宗商品
        $commodities = BulkCommodity::where('SKU', 'like', 'XSTORAGE_20_BULK_TEST_2022-01-22' . '%')->get();
        foreach ($commodities  as $commodity) {
            try {

                $outboundOrder = factory(BulkOutboundOrder::class)->create([
                    'user_id' => $commodity->user_id,
                    'warehouse_id' => $commodity->warehouse_id,
                    'type' => 'fba'
                ]);

                $orderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
                    'order_id' => $outboundOrder->id,
                    'shipping_channel_key' => 'fedex'
                ]);

                $orderDeliveryItem = factory(BulkOutboundOrderDeliveryItem::class)->create([
                    'delivery_id' => $orderDelivery->id,
                    'count' => Arr::random([1,2,3,4,5]),
                    'commodity_id' => $commodity->id
                ]);



                $outboundOrder->state = 'waiting_for_ship';
                $outboundOrder->save();

                //分箱
                $boxData = [
                    'id' => null,
                    'items' => [
                            [
                                'commodity_id' => $commodity->id,
                                'count' => $orderDeliveryItem->count,
                            ]
                        ],
                    'packing_material_id' => 1,
                    'type' => 'box',
                    'weight' => 1,
                ];

                $box = \DB::transaction(function () use ($orderDelivery, $boxData) {
                    $box = new BulkOutboundOrderDeliveryBox([
                        'weight' => $boxData['weight'],
                        'type' => isset($boxData['type']) ? $boxData['type'] : null,
                        'packing_material_id' => $boxData['packing_material_id'],
                    ]);

                    $orderDelivery->boxes()->save($box);

                    foreach ($boxData['items'] as $itemData) {
                        $item = new BulkOutboundOrderDeliveryBoxItem([
                            'count' => $itemData['count'],
                            'commodity_id' => $itemData['commodity_id']
                        ]);

                        $box->items()->save($item);
                    }

                });
                $outboundOrder->charge();
            } catch (\Exception $exception) {
                Helper::writeLog('bulk-outbound-order-test-error', $exception->getFile() . ':' . $exception->getLine() . ':' . $exception->getMessage());
            }
        }
    }
}
