<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

class WarehouseEntryWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            'ASN编码',
            '发货类型',
            '状态',
            '是否转运' , //大宗
            '至美通承运',
            '计划数量',
            '实到数量',
            '运单号/柜号',
            '备注',
            '创建时间',
            '首次上架时间',
            '发件人',
        ];
    }


    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {

            $row = [
                $item->entryId,
                $this->get_human_type($item->entry_type),
                $this->get_human_state($item->state),
                $item->is_transport ? '是' : '否',
                $item->is_official_shipper ? '是' : '否',
                $item->total_items_count,
                $item->total_items_real_count,
                $item->trackingNumber,
                $item->remark,
                $item->created_at,
                $item->created_at,
                $item->put_on_at,
                $item->sender
            ];
            $res[] = $row;
        }

        return $res;
    }

    protected function get_human_state($state){
        switch ($state){
            case 'draft':
                return '草稿';
            case 'confirmed':
                return '已提交';
            case 'shipping':
                return '在途';
            case 'reserved':
                return '已预约';
            case 'on_shelves':
                return '已上架';
            default:
                return $state;
        }
    }

    protected function get_human_type($entry_type){
        switch ($entry_type){
            case 'full':
                return '整柜';
            case 'express':
                return '快递';
            case 'partly':
                return '散卡';
            default:
                return $entry_type;
        }
    }

}
