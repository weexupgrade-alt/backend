<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;

class InboundOrderWriter extends DefaultWriter
{
    protected function header(): array
    {
        // @codingStandardsIgnoreStart
        return [
            '仓库',
            'ASN编码',
            '发货类型',
            '状态',
            '是否转运',
            '至美通承运',
            '计划数量',
            '实到数量',
            '运单号/柜号',
            '头程商品',
            '创建时间',
            '首次上架时间',
            '备注',
//            '发件人',
        ];
        // @codingStandardsIgnoreEnd
    }


    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            // 加载一下商品信息，导出商品SKU * 数量；
            /** @var InboundOrder $item */
            $item->load('items.commodity');
            $commodityCounts = []; // 用来累加相同 SKU 的数量
            foreach ($item->items as $boxItem) {
                $sku = $boxItem->commodity->SKU ?? ''; // 没有 SKU 就空
                if ($sku !== '') {
                    if (!isset($commodityCounts[$sku])) {
                        $commodityCounts[$sku] = 0;
                    }
                    $commodityCounts[$sku] += $boxItem->count;
                } else {
                    // 没有 SKU 的，单独用空键累加
                    if (!isset($commodityCounts[''])) {
                        $commodityCounts[''] = 0;
                    }
                    $commodityCounts[''] += $boxItem->count;
                }
            }
            // 拼接字符串
            $commoditySku = '';
            foreach ($commodityCounts as $sku => $count) {
                if ($sku === '') {
                    $commoditySku .= $count . ';';
                } else {
                    $commoditySku .= $sku . '*' . $count . ';';
                }
            }
            $row = [
                $item->warehouse->code,
                $item->entryId,
                $this->getHumanType($item->entry_type),
                $this->getHumanState($item->state),
                $item->is_transport ? Helper::trans('warehouse-commodities.Yes') : Helper::trans('warehouse-commodities.No'),
                $item->is_official_shipper ? Helper::trans('warehouse-commodities.Yes') : Helper::trans('warehouse-commodities.No'),
                $item->total_items_count,
                $item->total_items_real_count,
                $item->trackingNumber,
                $commoditySku,
                $item->created_at->format('Y-m-d H:i:s'),
                $item->put_on_at,
                $item->remark,
//                $item->sender
            ];
            $res[] = $row;
        }

        return $res;
    }

    protected function getHumanState($state)
    {
        switch ($state) {
            case 'draft':
                return Helper::trans('warehouse-commodities.state.draft');
            case 'confirmed':
                return Helper::trans('warehouse-commodities.state.confirmed');
            case 'shipping':
                return Helper::trans('warehouse-commodities.state.shipping');
            case 'reserved':
                return Helper::trans('warehouse-commodities.state.reserved');
            case 'on_shelves':
                return Helper::trans('warehouse-commodities.state.on_shelves');
            default:
                return $state;
        }
    }

    protected function getHumanType($entry_type)
    {
        switch ($entry_type) {
            case 'full':
                return Helper::trans('warehouse-commodities.full-container');
            case 'express':
                return Helper::trans('warehouse-commodities.express');
            case 'partly':
                return Helper::trans('warehouse-commodities.loose-card');
            default:
                return $entry_type;
        }
    }
}
