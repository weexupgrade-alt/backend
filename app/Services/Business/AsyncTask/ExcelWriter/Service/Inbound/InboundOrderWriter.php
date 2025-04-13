<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound;

use App\InboundOrder;
use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;

class InboundOrderWriter extends DefaultWriter
{
    protected function header(): array
    {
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
    }


    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            // 加载一下商品信息，导出商品SKU * 数量；
            /** @var InboundOrder $item */
            $item->load('items.commodity');
            $commoditySku = '';
            foreach ($item->items as $boxItem) {
                if (isset($boxItem->commodity->SKU)) {
                    /** @phpstan-ignore-next-line */
                    $commoditySku .= $boxItem->commodity->SKU . '*' . $boxItem->count . ';';
                } else {
                    $commoditySku .= $boxItem->count . ';';
                }
            }
            $row = [
                $item->warehouse->code,
                $item->entryId,
                $this->getHumanType($item->entry_type),
                $this->getHumanState($item->state),
                $item->is_transport ? '是' : '否',
                $item->is_official_shipper ? '是' : '否',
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
                return '草稿';
            case 'confirmed':
                return '已提交';
            case 'shipping':
                return '在途';
            case 'reserved':
                return '已预约';
            case 'on_shelves':
                return '已上架';
            default:
                return $state;
        }
    }

    protected function getHumanType($entry_type)
    {
        switch ($entry_type) {
            case 'full':
                return '整柜';
            case 'express':
                return '快递';
            case 'partly':
                return '散卡';
            default:
                return $entry_type;
        }
    }
}
