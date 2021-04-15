<?php

namespace App\Services\ExcelWriter;

use App\Commodity;
use App\BulkCommodity;
use Illuminate\Http\Response;
use League\Csv\Writer;

class BulkOutboundOrderWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '订单号',
            '订单类型',
            '跟踪号',
            'SKU',
            '状态',
            '创建时间',
        ];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            $res[] = [
                $item->orderId,
                $item->type,
                $item->trackings(),
                $item->skus(),
                $item->state,
                $item->created_at,
            ];
        }

        return $res;
    }
}
