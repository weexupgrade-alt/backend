<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

class OutboundOrderWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '订单ID',
            '参考号',
            '运输方式',
            '跟踪号',
            '订单状态',
            '收件国家',
            '收件州/省',
            '收件城市',
            '收件地址',
            '收件邮编',
            '收件人',
            '收件电话',
            '创建时间',
            '扫描出库时间',
            'Arrived Shipping Partner Facility的时间',
            'Delivered的时间',
            '订单商品',
        ];
    }

    private function getArrivedShippingTime($item)
    {
        if ($item->arrived_shipping_time) {
            $arr = explode(" ", trim($item->arrived_shipping_time));
            $months = [
                'january' => 1,
                'february' => 2,
                'march' => 3,
                'april' => 4,
                'may' => 5,
                'june' => 6,
                'july' => 7,
                'august' => 8,
                'september' => 9,
                'october' => 10,
                'november' => 11,
                'december' => 12
            ];
            if (isset($arr[0]) && isset($arr[1])) {
                return " " . $months[$arr[0]] . "/" . $arr[1];
            }
            return "";
        }
    }

    private function getDeliveredTime($item)
    {
        if ($item->delivered_time) {
            $shippingChannel = \App\ShippingChannel::getFromPool(
                $item->shipping_channel_key,
                $item->user_id,
                $item->warehouse_id,
                true
            );

            if ($shippingChannel->getAttribute('api') == 'osm' || $shippingChannel->getAttribute('api') == 'zipto_exp') {
                $arr = explode(" ", trim(strtolower($item->delivered_time)));
                $months = [
                    'january' => 1,
                    'february' => 2,
                    'march' => 3,
                    'april' => 4,
                    'may' => 5,
                    'june' => 6,
                    'july' => 7,
                    'august' => 8,
                    'september' => 9,
                    'october' => 10,
                    'november' => 11,
                    'december' => 12
                ];
                if (count($arr) == 2) {
                    if (isset($arr[0]) && isset($arr[1])) {
                        if (!isset($months[$arr[0]])) {
                            return '';
                        }
                        return rtrim($months[$arr[0]] . " " . $arr[1], ",");
                    }
                    return "";
                }
            }
            return $item->delivered_time;
        }

        return '';
    }

    private function getCommodityNames($item)
    {
        return $item->items->filter(function ($orderItem) {
            return $orderItem->commodity;
        })->map(function ($orderItem) {
            return "{$orderItem->commodity->SKU} * {$orderItem->count}";
        })->implode(', ');
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            if ($item->deleted_at) continue;

            $res[] = [
                $item->orderId,
                $item->ref_no,
                $item->shipping_channel_key,
                $item->tracking_no . "\t",
                $item->humanState(),
                $item->shipTo->country,
                $item->shipTo->state,
                $item->shipTo->city,
                ($item->shipTo->street1 . " " . $item->shipTo->street2),
                $item->shipTo->postal_code,
                $item->shipTo->contact_name,
                $item->shipTo->phone,
                $item->created_at,
                $item->scan_order_at,
                $this->getArrivedShippingTime($item),
                $this->getDeliveredTime($item),
                $this->getCommodityNames($item),
            ];
        }

        return $res;
    }
}
