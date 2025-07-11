<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Return;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;

class ReturnOrderWriter extends DefaultWriter
{
    /**
     * 整理表头
     * @return string[]
     */
    protected function header(): array
    {
        return [
            '仓库',
            '订单号',
            '追踪号',
            '参考号',
            '客户ID',
            '状态',
            '物流渠道',
            '产品编码',
            'SKU',
            '创建时间',
            '上架时间'
        ];
    }

    /**
     * 整理表数据，每个row 都是一行数据
     * @return array
     */
    protected function transform(): array
    {
        $res = [];
        foreach ($this->data as $item) {
            if ($item->deleted_at) {
                continue;
            }

            $row = [
                $item->warehouse->code,
                $item->orderId,
                $item->tracking_no ?: '',
                $item->ref_no ?: '',
                $item->user_id,
                $item->humanState(),
                $item->shipping_channel_key ?: '',
            ];
            $code = [];
            $sku = [];
            foreach ($item->items as $product) {
                $code[] = $product->commodity->barCode . '*' . $product->count;
                $sku[] = $product->commodity->SKU . '*' . $product->count;
            }
            $row[] = implode(';', $code);
            $row[] = implode(';', $sku);
            $row[] = $item->created_at->format('Y-m-d H:i:s');
            $row[] = $item->put_on_at ?? '-';

            $res[] = $row;
        }
        return $res;
    }
}
