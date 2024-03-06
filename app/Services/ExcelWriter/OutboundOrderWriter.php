<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

class OutboundOrderWriter extends DefaultWriter
{
    protected $hasDeleted;

    /**
     * 构造函数
     * @param mixed $data 数据
     * @param mixed $filename 文件名
     * @param bool $hasDeleted 是否包含已删除订单
     * @return void
     */
    public function __construct($data, $filename, $hasDeleted = false)
    {
        $this->data = $data;
        $this->filename = $filename;
        $this->hasDeleted = $hasDeleted;
    }

    protected function header(): array
    {
        return [
            '仓库',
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
            '条码',
            '店铺名',
            '备注',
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

    private function getCommodityProps($item)
    {
        $skus = [];
        $barCodes = [];
        foreach ($item->items as $_orderItem) {
            $commodity = $_orderItem->commodity;
            if (!$commodity) {
                continue;
            }
            $skus[] = $commodity->SKU . '*' . $_orderItem->count;
            $barCodes[] = $commodity->barCode . '*' . $_orderItem->count;
        }
        $skus = implode(', ', $skus);
        $barCodes = implode(', ', $barCodes);
        return ['SKUs' => $skus, 'barCodes' => $barCodes];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            if ($item->deleted_at && !$this->hasDeleted) {
                continue;
            }
            $commodityProps = $this->getCommodityProps($item);

            $row = [
                $item->warehouse->code,
                $item->orderId,
                $item->ref_no,
                $item->shipping_channel_key,
                $item->tracking_no . "\t",
                $item->humanState(),
                $item->shipTo ? $item->shipTo->country : "",
                $item->shipTo ? $item->shipTo->state : "",
                $item->shipTo ? $item->shipTo->city : "",
                $item->shipTo ? ($item->shipTo->street1 . " " . $item->shipTo->street2) : "",
                $item->shipTo ? $item->shipTo->postal_code : "",
                $item->shipTo ? $item->shipTo->contact_name : "",
                $item->shipTo ? $this->hardcodeToStr($item->shipTo->phone) : "",
                $this->hardcodeToStr($item->created_at),
                $this->hardcodeToStr($item->scan_order_at),
                $this->hardcodeToStr($this->getArrivedShippingTime($item)),
                $this->hardcodeToStr($this->getDeliveredTime($item)),
                $commodityProps['SKUs'],
                $commodityProps['barCodes'],
                $item->shop_name,
                $item->remark,
            ];
            /*foreach ($row as &$v) {
                $v = (string)$v;
            }*/
            $res[] = $row;
        }

        return $res;
    }
}
