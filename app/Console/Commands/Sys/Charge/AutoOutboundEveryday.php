<?php

namespace App\Console\Commands\Sys\Charge;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Console\Command;

/**
 * 每天早上根据业务给的表格，对符合条件的订单进行自动出库
 */
class AutoOutboundEveryday extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'auto-outbound-everyday';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Everyday Morning Auto Outbound';

    /**
     * 业务给的查询条件整理放到这里
     * // 需要整理为下面的格式：
     * //        $query = [
     * //            [
     * //                'commodities' => [['barCode' => '8317700043', 'count' => 1]],
     * //                'package' => null,
     * //                'actual_weight' => 363,
     * //                'actual_length' => 19,
     * //                'actual_width' => 12,
     * //                'actual_height' => 5,
     * //            ],
     * //        ];
     */
    public $query = [];

    /**
     * Execute the console command.
     * @throws LogicException
     */
    public function handle()
    {
        $query = $this->query;
        foreach ($query as $data) {
            $orders = OutboundOrder::query()
                ->where('state', 'sorted')
                ->where('warehouse_id', 1)
                // 注意修改日期
                ->where('created_at', '>=', now()->subMonth())
                ->where('order_type', '!=', OutboundOrder::TYPE_TRANSFER)
                ->when($data['commodities'] !== null, function ($q) use ($data) {
                    // 先匹配第一个条码
                    $q->whereHas('items', function ($query) use ($data) {
                        $query->whereHas('commodity', function ($query) use ($data) {
                            $query->where('barCode', $data['commodities'][0]['barCode']);
                        });
                    });
                })
                ->get();

            if ($orders->isEmpty()) {
                Helper::writeLog('auto-outbound-for-users', "No orders found for the given conditions");
                continue;
            } else {
                $orders = $orders->filter(function ($order) use ($data) {

                    if ($order->items->count() != count($data['commodities'])) {
                        return false;
                    }

                    // 进行全部的条码和数量匹配， 如果有一个不匹配， 则返回 false
                    $match = true;
                    foreach ($data['commodities'] as $commodity) {
                        $item = $order->items->first(function ($item) use ($commodity) {
                            return $item->commodity->barCode == $commodity['barCode'] && $item->count == $commodity['count'];
                        });
                        if (!$item) {
                            $match = false;
                            break;
                        }
                    }
                    if (!$match) {
                        Helper::writeLog('auto-outbound-for-users', "Unmatched order: {$order->orderId} Conditions: " . json_encode($data) . " Order details: " . json_encode($order->items->toArray()));
                    }
                    return $match;
                });
            }

            Helper::writeLog('auto-outbound-for-users', $data);
            Helper::writeLog('auto-outbound-for-users', "count: {$orders->count()}");
            Helper::writeLog('auto-outbound-for-users', "orderIds:" . json_encode($orders->pluck('orderId')->toArray()));

            $orders->each(function ($order) use ($data) {
                Helper::writeLog('auto-outbound-for-users', "Processing order: {$order->orderId}");

                if ($data['actual_weight']) {
                    $order->actual_weight = $data['actual_weight'];
                }

                // 实际长宽高都填写的情况下进行校正
                if ($data['actual_length'] && $data['actual_width'] && $data['actual_height']) {
                    if (!\App\Helper::isDimensionsCorrect($data['actual_length'], $data['actual_width'], $data['actual_height'])) {
                        [$data['actual_length'], $data['actual_width'], $data['actual_height']] = \App\Helper::dimensionsCorrect($data['actual_length'], $data['actual_width'], $data['actual_height']);
                    }
                }

                if ($data['package']) {
                    Helper::writeLog('auto-outbound-for-users', "Packing material: {$data['package']}");
                    /** @var \App\PackingMaterial $material*/
                    $material = \App\PackingMaterial::query()->find($data['package']);
                    $order->packing_charge = $material->charge;
                    $order->actual_height = $material->height;
                    $order->actual_width = $material->width;
                    $order->actual_length = $material->length;
                    $order->package_id = $material->id;
                    // 记录包材重量
                    $packageWeight = $material->weight;
                    // 出库重量 = 订单产品的重量 * 产品数量 + 包材的重量
                    if ($data['actual_weight']) {
                        $order->actual_weight = $data['actual_weight'];
                    } else {
                        $actualWeight = $packageWeight;
                        $order->items->each(function ($item) use (&$actualWeight) {
                            $actualWeight += ($item->count * $item->commodity->weight);
                        });
                        $order->actual_weight += $actualWeight;
                    }
                } else {
                    $order->actual_height = $data['actual_height'] ?? null;
                    $order->actual_width = $data['actual_width'] ?? null;
                    $order->actual_length = $data['actual_length'] ?? null;
                }

                $this->transferShippingChannel($order, $data);

                $order->scan_order_at = now();
                $order->dimension_unit = 'cm';
                $order->save();
                if ($order->canRunEvent('check_finish')) {
                    $order->runEvent('check_finish');
                }
            });
        }
    }

    /**
     * @param OutboundOrder $order
     * @param $data
     * @return void
     */
    public function transferShippingChannel($order, $data)
    {
        if ($order->isThird()) {
            return;
        }
        $shippingChannelTransform = $order->shippingChannelTransform([
            'width' => $data['actual_width'],
            'length' => $data['actual_length'],
            'height' => $data['actual_height'],
            'weight' => $data['actual_weight'],
        ]);
        if ($shippingChannelTransform) {
            $order->shipping_channel_key = $shippingChannelTransform['charge_shipping_channel'];
            $meta = ['shipping_channel_transform' => $shippingChannelTransform];
            $order->meta = $order->meta ? array_merge($order->meta, $meta) : $meta;
            $order->save();
        }
    }
}
