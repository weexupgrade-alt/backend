<?php

namespace App\Services\ExcelWriter;

use App\Helper;

/**
 * @deprecated 观察一段时间后，如果没有问题，可以删除
 */
class BulkCommodityStorageRecordsWriter extends DefaultWriter
{
    public function __construct($data, $filename)
    {
        Helper::deprecatedLog('BulkCommodityStorageRecordsWriter');
        $this->data = $data;
        $this->filename = $filename;
    }

    protected function header(): array
    {
        return [
            'ID',
            '商品',
            '条码',
            '类型',
            '数量',
            '变更前数量',
            '变更后数量',
            '订单号',
            '头程号',
            '储位',
            '仓库',
            '时间',
        ];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as &$item) {
            $res[] = [
                $item->id . "\t",
                $item->commodity_name,
                $item->commodity_barcode . "\t",
                $item->human_change_method,
                $item->add_quantity > 0 ? $item->add_quantity : $item->deduce_quantity,
                $item->before_quantity,
                $item->after_quantity,
                $item->order_no,
                $item->entry_no,
                $item->container = $item->rawContainer() ?? $item->container,
                $item->warehouse->code,
                $item->created_at . "\t",
            ];
        }
        return $res;
    }
}
