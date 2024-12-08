<?php

namespace App\Services\ExcelWriter;

use App\Commodity;
use Illuminate\Http\Response;
use League\Csv\Writer;

/**
 * @deprecated 观察一段时间后，如果没有被使用，就删除
 */
class CommodityWriter extends DefaultWriter
{
    protected function header(): array
    {
        \App\Helper::deprecatedLog('CommodityWriter');
        return [
            '仓库',
            '条码',
            'SKU',
            '分类',
            '产品中文名',
            '产品英文名',
            '产品描述',
            '申报价值',
            '重量(g)',
            '长*宽*高',
            '平台SKU',
            '海关编码',
            '原产地',
            '是否带电池',
            '网络地址',
            '状态	',
            '库存',
        ];
    }

    private function getVolume($item)
    {
        return "$item->length * $item->width * $item->height";
    }

    private function getTotalCount($item, $warehouseId)
    {
        if (get_class($item) == Commodity::class) {
            return $item->totalCountByWarehouse($warehouseId);
        } else {
            return $item->warehouseMountedCount($warehouseId);
        }
    }

    protected function transform(): array
    {
        $res = [];
        $warehouseId = $this->data['warehouseId'];

        foreach ($this->data['resources'] as $item) {
            $res[] = [
                $this->data['warehouseCode'],
                $item->barCode,
                $item->SKU,
                $item->category_name,
                $item->declareChineseName,
                $item->declareEnglishName,
                $item->description,
                $item->declareValue,
                $item->weight,
                $this->getVolume($item),
                $item->platformSKU,
                $item->hsCode,
                $item->provenance,
                ($item->hasBattery ? '是' : '否'),
                $item->url,
                (($item->state == 'enabled') ? '启用' : '停用'),
                $this->getTotalCount($item, $warehouseId),
            ];
        }

        return $res;
    }
}
