<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

class WarehouseEntryWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            'ASN编码',
            '发货类型',
            '状态',
            '是否转运' , //大宗
            '至美通承运',
            '计划数量',
            '实到数量',
            '运单号/柜号',
            '备注',
            '创建时间',
            '首次上架时间',
            '发件人',
        ];
    }


    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {

            $row = [
                $item->entryId,
                $item->entry_type,
                $item->state,
                $item->is_transport,
                $item->is_official_shipper,
                $item->total_items_count,
                $item->total_items_real_count,
                $item->trackingNumber,
                $item->remark,
                $item->created_at,
                $item->created_at,
                $item->put_on_at,
                $item->sender
            ];
            $res[] = $row;
        }

        return $res;
    }
}
