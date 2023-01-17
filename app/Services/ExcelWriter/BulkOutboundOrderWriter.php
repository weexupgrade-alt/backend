<?php

namespace App\Services\ExcelWriter;

use App\BulkOutboundOrder;
use App\Commodity;
use App\BulkCommodity;
use App\Helper;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use League\Csv\Writer;

class BulkOutboundOrderWriter extends DefaultWriter
{
    public static function selectFields() {
        return ['id', 'orderId', 'type', 'state', 'warehouse_id', 'created_at', 'deleted_at'];
    }

    protected function header(): array
    {
        return [
            '订单号',
            '订单类型',
            '参考号1',
            '参考号2',
            '跟踪号',
            'SKU',
            '状态',
            '是否删除',
            '仓库ID',
            '创建时间',
        ];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as &$item) {
            if ($item->deleted_at) continue;
            $item->makeCachedTrackings();

            $res[] = [
                $item->orderId,
                $item->type,
                $item->getDeliveryAttributesBy('reference_1'),
                $item->getDeliveryAttributesBy('reference_2'),
                $item->cached_trackings,
                $item->getCachedSkus(false, 2, true),
                $item->state,
                $item->deleted_at ? '是' : '否',
                $item->warehouse_id,
                $item->created_at,
            ];

        }
        //Helper::logTest(DB::getQueryLog());
        return $res;
    }
}
