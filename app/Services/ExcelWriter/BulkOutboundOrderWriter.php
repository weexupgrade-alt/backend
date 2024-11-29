<?php

namespace App\Services\ExcelWriter;

use App\BulkOutboundOrder;
use App\Helper;
use App\OutboundOrderDelivery;
use App\Warehouse;
use App\Services\Notify\Feishu;

/**
 * @deprecated 观察一段时间后，可以删除
 */
class BulkOutboundOrderWriter extends DefaultWriter
{
    private const HANDLE_EXPORT_DATA = 500;

    public static function selectFields()
    {
        return ['id', 'orderId', 'type', 'state', 'warehouse_id', 'created_at', 'deleted_at', 'price_table'];
    }

    // 小包可能出现的费用条目
    protected $priceNameList = [
        '运费' => 0.00,
        '处理费' => 0.00,
        '包材费' => 0.00,
        '品类费' => 0.00,
        '换标费' => 0.00,
        '超长附加费' => 0.00,
        '超重附加费' => 0.00,
        '超大件附加费' => 0.00,
        '偏远地址附加费' => 0.00,
        '旺季附加费' => 0.00,
        '自提费' => 0.00,
    ];

    protected function header(): array
    {
        Helper::deprecatedLog('BulkOutboundOrderWriter');
        return array_merge([
            '订单号',
            '订单类型',
            '参考号1',
            '参考号2',
            '跟踪号',
            'SKU',
            '条码',
            '计费重量',
            '状态',
            '是否删除',
            '仓库',
            '收件邮编',
            '创建时间',
            '费用总金额',
        ], array_keys($this->priceNameList));
    }

    private function getPriceList($item): array
    {
        $priceList = $this->priceNameList;
        $sum = 0.00;
        // 查看下是否有费用数据
        if ($item->state != BulkOutboundOrder::STATE_FINISHED || empty($item->getAttributes()['price_table'])) {
            return [$sum, collect($priceList)->values()->toArray()];
        }
        // 开始整理费用数据
        $priceTable = json_decode($item->getAttributes()['price_table'], true);
        foreach ($priceTable['items'] as $priceItem) {
            $priceName = $priceItem['name'];
            $price = floatval($priceItem['price']);
            $sum += $price;
            if (!in_array($priceName, array_keys($priceList))) {
                Feishu::sendNotifyText("大宗订单导出：费用条目：{$priceName} 没有在导出列表中，请尽快加上", 'info', ['outbound_order']);
                continue;
            }
            $priceList[$priceName] = $price;
        }
        return [$sum, collect($priceList)->values()->toArray()];
    }

    private function getHandleData($orderIds, &$handleData)
    {
        // 批量去查询 delivery
        $deliveryBatch = OutboundOrderDelivery::query()
            ->whereIn('order_id', $orderIds)
            ->with([
                'shipTo',
                'items',
                'items.commodity',
                'boxes.items.commodity'
            ])
            ->get()
            ->groupBy('order_id');

        foreach ($deliveryBatch as $orderId => $deliveries) {
            $handleData[$orderId]['weight'] = $deliveries->pluck('boxes')->flatten()->sum('weight');
            $handleData[$orderId]['postal_code'] = $deliveries->first()->shipTo->postal_code ?? 0;
            $handleData[$orderId]['tracking'] = $deliveries->pluck('boxes')->flatten()->reduce(function ($carry, $box) {
                return $box->tracking_no ? $carry . $box->tracking_no . "; " : $carry;
            }, '');
            $handleData[$orderId]['skus'] = $deliveries->pluck('items')->flatten()->reduce(function ($carry, $item) {
                return $carry . $item->commodity->SKU . "*" . $item->count . "; ";
            }, '');
            $handleData[$orderId]['barcodes'] = $deliveries->pluck('items')->flatten()->reduce(function ($carry, $item) {
                return $carry . $item->commodity->barCode . "*" . $item->count . "; ";
            }, '');
            $handleData[$orderId]['reference_1'] = $deliveries->pluck('reference_1')->reduce(function ($carry, $item) {
                return $item ? $carry . $item . "; " : $carry;
            }, '');
            $handleData[$orderId]['reference_2'] = $deliveries->pluck('reference_2')->reduce(function ($carry, $item) {
                return $item ? $carry . $item . "; " : $carry;
            }, '');
        }
    }

    protected function transform(): array
    {
        $res = [];

        $dataCount = count($this->data);
        $handleData = [];
        // 每次 拿取 500条数据来批量的整理导出数据内容
        if ($dataCount <= self::HANDLE_EXPORT_DATA) {
            // 直接一次去批量去拿取数据处理完
            $orderIds = $this->data->pluck('id');
            $this->getHandleData($orderIds, $handleData);
        } else {
            for ($i = 0; $i < ($dataCount / self::HANDLE_EXPORT_DATA); $i++) {
                $orderIds = $this->data->slice($i * self::HANDLE_EXPORT_DATA, self::HANDLE_EXPORT_DATA)->pluck('id');
                $this->getHandleData($orderIds, $handleData);
            }
        }

        foreach ($this->data as &$item) {
            list($sum, $priceList) = $this->getPriceList($item);

            $res[] = array_merge([
                $item->orderId,
                $item->type,
                $handleData[$item->id]['reference_1'] ?? "",
                $handleData[$item->id]['reference_2'] ?? "",
                $handleData[$item->id]['tracking'] ?? "",
                $handleData[$item->id]['skus'] ?? "",
                $handleData[$item->id]['barcodes'] ?? "",
                ($item->state == BulkOutboundOrder::STATE_FINISHED) ? ($handleData[$item->id]['weight'] ?? 0.00) : 0.00,
                $item->state,
                $item->deleted_at ? '是' : '否',
                Warehouse::singleton($item->warehouse_id)->code,
                $handleData[$item->id]['postal_code'] ?? 0.00,
                $item->created_at->format('Y-m-d H:i:s'),
                $sum,
            ], $priceList);
        }
        //Helper::logTest(DB::getQueryLog());
        return $res;
    }
}
