<?php

namespace App;

/**
 * App\PendingCommodity
 *
 * @property int $id ID
 * @property string $data_type 类型:小包/大宗/通用三种类型
 * @property string|null $SKU SKU
 * @property string|null $barCode barCode
 * @property string|null $declareEnglishName 申报英文名称
 * @property string|null $declareChineseName 申报中文名称
 * @property string|null $description 描述
 * @property string|null $declareValue 申报价值
 * @property string|null $weight 重量
 * @property string|null $length 长
 * @property string|null $width 宽
 * @property string|null $height 高
 * @property string|null $platformSKU 平台SKU
 * @property string|null $platformSKUs 平台SKUs
 * @property string|null $hsCode 海关编码
 * @property string|null $provenance 原产地
 * @property bool|null $hasBattery 是否含有电池
 * @property string|null $state 状态
 * @property string|null $image 图片
 * @property string|null $url 网络地址
 * @property int|null $category_id 分类id
 * @property int|null $sorting_count
 * @property int|null $deprecated_storage_count bulk
 * @property int|null $user_id 客户id
 * @property int|null $lower_than 库存提醒
 * @property int|null $return_scan bulk
 * @property string|null $shopify_id shopify_id-commodity
 * @property string|null $merged_at 合并时间
 * @property int|null $merged_commodity_id 被合并产品ID
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property bool $need_measure 是否需要测量
 * @property int|null $unique_commodity_id 唯一产品表对应的id
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property mixed $bar_code
 * @property-read mixed $category_name
 * @property-read mixed $declare_name
 * @property-read mixed $image_url
 * @property-write mixed $declare_chinese_name
 * @property-write mixed $declare_english_name
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorageBoxCommodity[] $storageItems
 * @property-read int|null $storage_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\InboundOrderBoxItem[] $entryBoxItems
 * @property-read int|null $entry_box_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ReturnPlanEntryBoxItem[] $returnBoxItem
 * @property-read int|null $return_box_item_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorage[] $warehouseStorage
 * @property-read int|null $warehouse_storage_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\CommodityWarehouse[] $warehouses
 * @property-read int|null $warehouses_count
 */
class PendingCommodity extends Commodity
{
    protected $table = 'v2_commodities';

    /**
     * Prepare a date for array / JSON serialization.
     *
     * @param  \DateTimeInterface  $date
     * @return string
     */
    protected function serializeDate(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}
