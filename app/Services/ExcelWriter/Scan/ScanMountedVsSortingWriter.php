<?php

namespace App\Services\ExcelWriter\Scan;

use App\Commodity;
use App\OutboundOrder;
use App\Services\ExcelWriter\DefaultWriter;
use App\Warehouse;
use Illuminate\Http\Response;
use League\Csv\Writer;

class ScanMountedVsSortingWriter extends DefaultWriter
{

    protected $warehouses = null;

    protected function header(): array
    {
        $arr = [
            '仓库',
            '商品ID',
            '商品Sku',
            'User ID',
            'Mounted Count',
            'Sorting Count',
            'Orders',
        ];

        return $arr;
    }

    protected function warehouses()
    {
        if (is_null($this->warehouses)) {
            $this->warehouses = Warehouse::query()->get()->keyBy('id');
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
            $commodity = Commodity::findOrFail($item['commodity']);

            $row = [
                $warehouses[$item['warehouse']]->code,
                $commodity->id,
                $commodity->SKU,
                $commodity->user_id,
                is_null($item['mountedCount']) ? 'null' : $item['mountedCount'],
                $item['orderSortingCount'],
            ];

            $orders = [];
            foreach ($item['orderIds'] as $_oid) {
                $orders[] = OutboundOrder::where('id', $_oid)->value('orderId');
            }
            $row[] = join(',', $orders);

            $res[] = $row;
        }

        return $res;
    }
}
