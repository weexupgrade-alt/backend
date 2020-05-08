<?php

namespace App;

/**
 * App\InventoryLog
 *
 * @property int $id
 * @property int $addQuantity
 * @property int $deduceQuantity
 * @property int $beforeQuantity
 * @property int $afterQuantity
 * @property string $containerId
 * @property int $commodityId
 * @property string $storage_area
 * @property string $changeMethod
 * @property string|null $remark
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string $total_quantity
 * @property int $warehouse_id
 * @property int|null $user_id
 * @property-read \App\Commodity $commodity
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog hideAutoOperation()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereAddQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereAfterQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereBeforeQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereChangeMethod($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereContainerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereDeduceQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereStorageArea($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereTotalQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryLog whereWarehouseId($value)
 * @mixin \Eloquent
 */
class InventoryLog extends AppModel
{
    // 小包头程上架
    const CHANGE_METHOD_WARE_HOUSE_ENTRY = 'warehouse-entry';
    // 小包出库
    const CHANGE_METHOD_OUTBOUND_ORDER = 'outbound-order';
    // 退件上架
    const CHANGE_METHOD_RETURN_ORDER = 'return-order';
    // 退件认领
    const CHANGE_METHOD_RETURN_CLAIM = 'return-claim';
    // 小转大
    const CHANGE_METHOD_TO_BULK_COMMODITY = 'change-to-bulk-commodity';

    // 大宗头程上架
    const CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY = 'bulk-warehouse-entry';
    // 大宗出库
    const CHANGE_METHOD_BULK_OUTBOUND_ORDER = 'bulk-outbound-order';
    // 退仓入库
    const CHANGE_METHOD_RETURN_PLAN_ENTRY = 'return-plan-entry';
    // 异常货物入库
    const CHANGE_METHOD_RETURN_PLAN_ERROR = 'return-plan-error';
    // 大转小
    const CHANGE_METHOD_TO_COMMON_COMMODITY = 'change-to-common-commodity';

    const CHANGE_METHOD_AUTO_TRANSFER = 'auto-transfer';
    const CHANGE_METHOD_SCATTERED_PUT_AWAY = 'scattered-put-away';
    const CHANGE_METHOD_INVENTORY_CHECK = 'inventory-check';

    const AREA_STACK = 'stack';
    const AREA_RACK = 'rack';
    const AREA_BULK = 'bulk';

    protected $fillable = [
        'storage_area',
        'changeMethod',
        'beforeQuantity',
        'afterQuantity',
        'addQuantity',
        'deduceQuantity',
        'containerId',
        'commodityId',
        'remark',
        'total_quantity',
        'warehouse_id',
        'user_id',
    ];

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodityId');
    }

    public function scopeHideAutoOperation($query)
    {
        return $query->whereNotIn('changeMethod', [
            static::CHANGE_METHOD_AUTO_TRANSFER,
        ]);
    }

    public function humanWarehouseArea()
    {
        switch ($this->storage_area) {
            case static::AREA_RACK:
                return '流通区';
            case static::AREA_STACK:
                return '密集区';
            case static::AREA_BULK:
                return '大宗货物';
        }
        return '-';
    }

    public function humanChangeMethod()
    {
        switch ($this->changeMethod) {
            case static::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                return '零星上下架';
            case static::CHANGE_METHOD_WARE_HOUSE_ENTRY:
                return '入库单入库';
            case static::CHANGE_METHOD_INVENTORY_CHECK:
                return '库存盘点';
            case static::CHANGE_METHOD_RETURN_ORDER:
                return '退件订单入库';
            case static::CHANGE_METHOD_OUTBOUND_ORDER:
                return '订单出库';
            case 'migration':
                return '数据迁移';
            case 'change-to-common-commodity':
                return '大宗货物转移';
            default:
                return $this->changeMethod;
        }
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.warehouse-storages.full-access",
            $currentWarehouse
        );
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
    }
}
