<?php

namespace App\Services\ExcelWriter;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Commodity;
use App\BulkCommodity;
use App\Helper;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use League\Csv\Writer;
use App\Services\Notify\Feishu;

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

    private function getPostalCodeAndWeight($orderIds, &$handleData)
    {
        // 批量去查询 delivery
        $deliveryBatch = BulkOutboundOrderDelivery::query()
            ->whereIn('order_id', $orderIds)
            ->with([
                'shipTo',
            ])
            ->get()
            ->keyBy('order_id');

        // 将 500条数据循环看下，哪些是完成的，然后找到完成订单的 delivery_id, 然后再拿这些id去查询箱子
        $finishedOrderId = $this->data->filter(function ($item) {
            return $item->state == BulkOutboundOrder::STATE_FINISHED;
        })->pluck('id')->toArray();

        // 首先拿到完成的订单的 delivery_id
        $finishedDeliveryBatchIds = $deliveryBatch->filter(function ($item2) use ($finishedOrderId) {
            return in_array($item2->order_id, $finishedOrderId);
        });

        // 开始去批量查询箱子
        $boxBatch = BulkOutboundOrderDeliveryBox::query()
            ->whereIn('delivery_id', $finishedDeliveryBatchIds->pluck('id'))
            ->with([
                'packingMaterial',
                'items.commodity'
            ])
            ->get()
            ->groupBy('delivery_id');

        // 将查询到的箱子的数据 通过 delivery_id 来整理到 handleData 中
        // 给 deliveryBatch 给转化下 以 自身id为key，方便查询
        $deliveryBatchById = $deliveryBatch->keyBy('id')->toArray();
        foreach ($boxBatch as $deliveryId => $boxes) {
            $delivery = $deliveryBatchById[$deliveryId];
            if (empty($delivery)) {
                continue;
            }
            $orderId = $delivery['order_id'];
            if (!empty($handleData[$orderId]['weight'])) {
                $handleData[$orderId]['weight'] += $boxes->pluck('weight')->sum();
            } else {
                $handleData[$orderId] = [
                    'weight' => $boxes->pluck('weight')->sum(),
                ];
            }
        }

        // 整理所有订单的 邮编
        foreach ($deliveryBatch->toArray() as $orderId => $batch) {
            $handleData[$orderId]['postal_code'] = $batch['ship_to']['postal_code'] ?? 0;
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
            $this->getPostalCodeAndWeight($orderIds, $handleData);
        } else {
            for ($i = 0; $i < ($dataCount / self::HANDLE_EXPORT_DATA); $i++) {
                $orderIds = $this->data->slice($i * self::HANDLE_EXPORT_DATA, self::HANDLE_EXPORT_DATA)->pluck('id');
                $this->getPostalCodeAndWeight($orderIds, $handleData);
            }
        }

        foreach ($this->data as &$item) {
            $item->makeCachedTrackings();
            list($sum, $priceList) = $this->getPriceList($item);

            $res[] = array_merge([
                $item->orderId,
                $item->type,
                $item->getDeliveryAttributesBy('reference_1'),
                $item->getDeliveryAttributesBy('reference_2'),
                $item->cached_trackings,
                $item->getCachedSkus(false, 2, true),
                $item->getCachedBarCodes(false, 2, true),
                ($item->state == BulkOutboundOrder::STATE_FINISHED) ? ($handleData[$item->id]['weight'] ?? 0.00) : 0.00,
                $item->state,
                $item->deleted_at ? '是' : '否',
                $item->warehouse->code,
                $handleData[$item->id]['postal_code'] ?? 0.00,
                $item->created_at,
                $sum,
            ], $priceList);
        }
        //Helper::logTest(DB::getQueryLog());
        return $res;
    }
}
