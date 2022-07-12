<?php

namespace App\Services\ExcelWriter;

use App\Warehouse;
use Illuminate\Http\Response;
use League\Csv\Writer;

class ScanStorageCountDiffWriter extends DefaultWriter
{
    protected $warehouses = null;

    protected function header(): array
    {
        $warehouses = $this->warehouses();
        $arr = [
            '商品ID',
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
            }else {
                $item = json_decode($v, true);
            }
            
            $row = [
                $item['commodityId'],
                $item['commodityBarcode'],
                $item['commoditySku'],
            ];

            foreach ($warehouses as $w) {
                $row[] = $item['warehouses'][$w->code]['mounted_count'];
                $row[] = $item['warehouses'][$w->code]['storage_count'];
            }
            $row[] = $item['commodityName'];

            $res[] = $row;
        }

        return $res;
    }
}
