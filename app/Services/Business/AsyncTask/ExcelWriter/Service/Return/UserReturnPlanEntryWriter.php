<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Return;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;

class UserReturnPlanEntryWriter extends DefaultWriter
{
    private function getCommodityInfo($box)
    {
        $infos = [];

        foreach ($box->items as $item) {
            $infos[] = $item->commodity->barCode . " * " . $item->count;
        }

        return implode('; ', $infos);
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data['resources'] as $item) {
            foreach ($item->boxes as $box) {
                $res[] = [
                    $item->warehouse->code,
                    $item->entryId,
                    $box->trackingNumber,
                    $this->getCommodityInfo($box),
                    $item->sender,
                    ($item->is_truck ? 'YES' : 'NO'),
                    $item->humanState(),
                    $item->scan_order_at,
                    $item->user_id,
                ];
            }
        }

        return $res;
    }

    protected function header(): array
    {
        return [
            '仓库',
            '订单号',
            '跟踪号',
            '产品信息',
            '发件人',
            '是否卡车',
            '状态',
            '清点时间',
            '客户ID',
        ];
    }
}
