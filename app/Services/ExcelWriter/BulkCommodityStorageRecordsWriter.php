<?php

namespace App\Services\ExcelWriter;

use App\InventoryLog;

class BulkCommodityStorageRecordsWriter extends DefaultWriter
{
    private $isChinese;


    public function __construct($data, $filename)
    {
        $this->data = $data;
        $this->filename = $filename;
        $this->isChinese = \App::getLocale() == 'zh_CN';
    }

    public static function selectFields()
    {
        return ['id', 'user_id', 'warehouse_id', 'commodity_name', 'commodity_barcode', 'add_quantity', 'deduce_quantity', 'before_quantity', 'after_quantity', 'change_method', 'container_id', 'container', 'order_no', 'entry_no', 'order_type', 'created_at'];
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
                self::getType($item->change_method, $item->add_quantity, $item->order_type),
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

    protected function getType(string $change_method, int $add_quantity, $order_type)
    {
        $type = '';

        switch ($change_method) {
            case InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                $name = $add_quantity > 0 ? '零星上架' : '零星下架';
                $type =  $this->isChinese ? $name : 'BULK SCATTER PUTAWAY';
                break;
            case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY:
                $type =  $this->isChinese ? '小转大' : 'CHANGE TO BULK COMMODITY';
                break;
            case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY:
                $type =  $this->isChinese ? '大转小' : 'CHANGE TO COMMON COMMODITY';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY:
                $type =  $this->isChinese ? '头程入库' : 'BULK WAREHOUSE ENTRY';
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY:
                $type =  $this->isChinese ? '退仓入库' : 'RETURN PLAN ENTRY';
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE:
                $type =  $this->isChinese ? '退仓计划删除' : 'RETURN PLAN DELETE';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                $type =  $this->isChinese ? '弃置' : 'BULK COMMODITY DISCARD';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER:
                $type =  $this->isChinese ? '出库' : 'BULK OUTBOUND ORDER' . "({$order_type})";
                $type .=  '(' . $order_type . ')';
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR:
                $type =  $this->isChinese ? '换标' : 'BULK COMMODITY CHANGE BARCODE';
                break;
            default:
                $type = $change_method;
        }

        return $type;
    }
}
