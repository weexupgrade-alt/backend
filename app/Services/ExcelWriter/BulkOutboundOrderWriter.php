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
            '仓库ID',
            '创建时间',
        ];
    }

    protected function transform(): array
    {
        $res = [];
        $warehouseId = $this->data['warehouseId'];

        foreach ($this->data['resources'] as $item) {
            $res[] = [
                $item->orderId,
                $item->type,
                $item->trackings(),
                $item->skus(),
                $item->state,
                $warehouseId,
                $item->created_at,
            ];
        }

        return $res;
    }
}
