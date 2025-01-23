<?php

namespace App\Services\AsyncTask\ExcelWriter\Service\Outbound;

use App\OutboundOrder;
use App\Services\AsyncTask\ExcelWriter\Service\DefaultWriter;
use App\Services\Notify\Feishu;

class OutboundOrderWriter extends DefaultWriter
{
    protected $hasDeleted;

    // 小包可能出现的费用条目
    protected $priceNameList = [
        '运费' => 0.00,
        '签收费' => 0.00,
        '处理费' => 0.00,
        '品类费' => 0.00,//大宗指定费用
        '换标费' => 0.00,//大宗指定费用
        '自提费' => 0.00,//大宗指定费用
        '超长附加费' => 0.00,
        '旺季附加费' => 0.00,
        '超大件附加费' => 0.00,
        '偏远地址附加费' => 0.00,
        '包材费' => 0.00,
        '超重附加费' => 0.00,
        '运费附加费' => 0.00,
        '住宅地址附加费' => 0.00,
        '服务费' => 0.00,
        '燃油费' => 0.00,
        '加州地区附加费' => 0.00,
//        '包装费' => 0.00,   //gzy:追溯到2018年使用的费用
//        '基础运费' => 0.00,
    ];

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
        return array_merge([
            '仓库',
            '订单类型',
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
//            'Arrived Shipping Partner Facility的时间',
            'Delivered的时间',
            '订单商品',
            '条码',
            '店铺名',
            '备注',
            '出库长',
            '出库宽',
            '出库高',
            '实重',
            '计费重量',
            '投递状态',
            '费用总金额',
        ], array_keys($this->priceNameList));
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

    private function getPriceList($item): array
    {
        $priceList = $this->priceNameList;
        $sum = 0.00;
        if ($item->state != OutboundOrder::STATE_FINISHED || empty($item->getAttributes()['price_table'])) {
            return [$sum, collect($priceList)->values()->toArray()];
        }
        // 开始整理费用数据
        $priceTable = json_decode($item->getAttributes()['price_table'], true);
        foreach ($priceTable['items'] as $priceItem) {
            $priceName = $priceItem['name'];
            $price = floatval($priceItem['price']);
            $sum += $price;
            if (!in_array($priceName, array_keys($priceList))) {
                Feishu::sendNotifyText("小包订单导出：费用条目：{$priceName} 没有在导出列表中，请尽快加上", 'info', ['outbound_order']);
                continue;
            }
            $priceList[$priceName] = $price;
        }
        return [$sum, collect($priceList)->values()->toArray()];
    }

    protected function transform(): array
    {
        $res = [];

        $this->data->load(['items.commodity','shipTo']);

        foreach ($this->data as $item) {
            if ($item->deleted_at && !$this->hasDeleted) {
                continue;
            }
            $trackingsArr = $item->makeCachedTrackings(true);
            // 转化为前端使用的格式
            $item->skus = $item->getCachedSkus(true, 2);

            $references = '';
            $has_custom_channel = false;
            foreach ($item->deliveries as $info) {
                $references = $info->reference_1 ?? $info->reference_2;
                if ($info->custom_channel == 1) {
                    $has_custom_channel = true;
                }
            }
            $item->has_custom_channel = $has_custom_channel;
            $item->references = $references;
            $weight = $item->charged_meta['weight'] ?? 0;
            $tracking = $item->tracking_no;
            $shipping_channel_key = $item->shipping_channel_key;
            $commodityProps = $this->getCommodityProps($item);
            if ($item->isBulkOrder()) {
                $shipping_channel_key = $item->deliveries->isNotEmpty()
                    ? $item->deliveries->first()->shipping_channel_key : '';
                $item->ship_to = $item->deliveries->isNotEmpty() ? $item->deliveries->first()->ship_to : '';
                $weight = $item->deliveries->pluck('boxes')->flatten()->sum('weight');
                $tracking = $item->trackings(true, 2, $trackingsArr);
                $commodityProps['SKUs'] = $item->deliveries->pluck('items')->flatten()->reduce(function ($carry, $item) {
                    return $carry . $item->commodity->SKU . "*" . $item->count . "; ";
                }, '');
                $commodityProps['barCodes'] = $item->deliveries->pluck('items')->flatten()->reduce(function ($carry, $item) {
                    return $carry . $item->commodity->barCode . "*" . $item->count . "; ";
                }, '');
            }
            list($sum, $priceList) = $this->getPriceList($item);

            $row = array_merge([
                $item->warehouse->code,
                $item->order_type,
                $item->orderId,
                $item->ref_no ?? $references . "\t",
                $shipping_channel_key,
                $tracking . "\t",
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
                //                $this->hardcodeToStr($this->getArrivedShippingTime($item)),//msg：gzy:查记录 几年前使用该字段 现废弃
                $this->hardcodeToStr($this->getDeliveredTime($item)),
                $commodityProps['SKUs'],
                $commodityProps['barCodes'],
                $item->shop_name,
                $item->remark,
                $item->actual_length ?? 'N/A',
                $item->actual_width ?? 'N/A',
                $item->actual_height ?? 'N/A',
                $item->actual_weight ?? 'N/A',
                $weight,
                $item->delivery_info ?? '',
                $sum,
            ], $priceList);
            /*foreach ($row as &$v) {
                $v = (string)$v;
            }*/
            $res[] = $row;
        }

        return $res;
    }
}
