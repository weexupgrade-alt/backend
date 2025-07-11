<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Outbound;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;

class OutboundOrderBoxWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '箱号',
            '条码',
            'SKU',
            '数量',
            '重量',
            'Tracking',
            '长',
            '宽',
            '高',
        ];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            $res[] = [
                $item['boxId'],
                $item['barCode'],
                $item['SKU'],
                $item['count'],
                $item['weight'],
                $item['tracking'],
                $item['length'],
                $item['width'],
                $item['height'],
            ];
        }

        return $res;
    }
}
