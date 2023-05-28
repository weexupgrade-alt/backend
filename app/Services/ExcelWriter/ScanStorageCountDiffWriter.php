<?php

namespace App\Services\ExcelWriter;

use App\BulkCommodity;
use App\Warehouse;
use Illuminate\Http\Response;
use League\Csv\Writer;

class ScanStorageCountDiffWriter extends DefaultWriter
{
    protected $warehouses = null;

    //protected $users = [];

    protected function header(): array
    {
        $warehouses = $this->warehouses();
        $arr = [
            '商品ID',
            'User ID',
            '条码',
            'SKU',
        ];

        foreach ($warehouses as $w) {
            $arr[] = $w->code . '_mounted';
            $arr[] = $w->code . '_storage';
        }
        $arr[] = '名称';

        return $arr;
    }

    protected function warehouses()
    {
        if (is_null($this->warehouses)) {
            $this->warehouses = Warehouse::query()->get();
        }
        return $this->warehouses;
    }

    protected function transform(): array
    {
        $res = [];
        $warehouses = $this->warehouses();

        foreach ($this->data as $v) {
            if (is_array($v)) {
                $item = $v;
            } else {
                $item = json_decode($v, true);
            }
            $item['userId'] = BulkCommodity::query()->where('id', $item['commodityId'])->value('user_id');

            $row = [
                $item['commodityId'],
                $item['userId'],
                $item['commodityBarcode'],
                $item['commoditySku'],
            ];

            foreach ($warehouses as $w) {
                if (
                    $item['warehouses'][$w->code]['mounted_count'] == 0
                    && $item['warehouses'][$w->code]['storage_count'] == 0
                ) {
                    $item['warehouses'][$w->code]['mounted_count'] = '-';
                    $item['warehouses'][$w->code]['storage_count'] = '-';
                }
                $row[] = $item['warehouses'][$w->code]['mounted_count'];
                $row[] = $item['warehouses'][$w->code]['storage_count'];
            }
            $row[] = $item['commodityName'];

            $res[] = $row;
        }

        return $res;
    }
}
