<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

class BulkWarehouseCommodityWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '仓库',
            '条码',
            'SKU',
            '客户ID',
            '申报中文名称',
            '申报英文名称',
            '头程上架数',
            '小包转存数',
            '退仓数',
            '在库总数量',
        ];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data['resources'] as $item) {
            $res[] = [
                $this->data['warehouseCode'],
                $item->barCode,
                $item->SKU,
                $item->user_id,
                $item->declareChineseName,
                $item->declareEnglishName,
                $item->in_stock_count_detail['bulk_warehouse_entry'],
                $item->in_stock_count_detail['from_commodity'],
                $item->in_stock_count_detail['return_plan_entry'],
                $item->in_stock_count,
            ];
        }

        return $res;
    }
}
