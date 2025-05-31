<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound;

use App\Helper;
use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;

class InboundOrderShowWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '运单号/柜号',
            '仓库',
            '备注',
            '箱子',
            'SKU',
            '条码' ,
            '申报中文名称',
            '申报英文名称',
            '重量(g)',
            '申报价值',
            '数量',
        ];
    }


    protected function transform(): array
    {
        $res = [];
        $warehouse = $this->data->warehouse->code ?? '';
        $remark = $this->data->remark;
        $trackingNumber = $this->data->trackingNumber;
        foreach ($this->data->boxes as $k => $itemBox) {
            foreach ($itemBox->items as $item) {
                $row = [
                    $trackingNumber,
                    $warehouse,
                    $remark,
                    Helper::trans('warehouse-entries.box') . $itemBox->boxId,
                    $item->commodity->SKU ?? '',
                    $item->commodity->barCode ?? '',
                    $item->commodity->declareChineseName ?? '',
                    $item->commodity->declareEnglishName ?? '',
                    $item->commodity->weight ?? '',
                    $item->commodity->declareValue ?? '',
                    $item->count,
                ];
                $res[] = $row;
            }
        }
        return $res;
    }
}
