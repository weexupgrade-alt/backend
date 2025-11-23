<?php

namespace App;

use App\Jobs\SfExpress\SfInventoryChangePush;
use App\Jobs\Temu\WarehouseInventoryChangePush;
use App\Models\TemuSkuMap;
use App\Observers\UserDisableObserver;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\InventoryLog
 *
 * @property string $change_method
 * @property-read \App\Commodity|null $commodity
 * @property-read mixed $human_change_method
 * @property-write mixed $remark
 * @property-read \App\Warehouse|null $warehouse
 */
class InventoryLog extends AppModel
{
    use HasSnowflakePrimary;
    use SoftDeletes;

    // 小包头程上架
    public const CHANGE_METHOD_WARE_HOUSE_ENTRY = 'warehouse-entry';
    // 小包出库
    public const CHANGE_METHOD_OUTBOUND_ORDER = 'outbound-order';
    // 退件上架
    public const CHANGE_METHOD_RETURN_ORDER = 'return-order';
    // 退件认领
    public const CHANGE_METHOD_RETURN_CLAIM = 'return-claim';
    // 小转大
    public const CHANGE_METHOD_TO_BULK_COMMODITY = 'change-to-bulk-commodity';

    // 大宗头程上架
    public const CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY = 'bulk-warehouse-entry';
    // 大宗出库
    public const CHANGE_METHOD_BULK_OUTBOUND_ORDER = 'bulk-outbound-order';
    // 退仓入库
    public const CHANGE_METHOD_RETURN_PLAN_ENTRY = 'return-plan-entry';
    // 异常货物入库
    public const CHANGE_METHOD_RETURN_PLAN_ERROR = 'return-plan-error';
    // 大转小
    public const CHANGE_METHOD_TO_COMMON_COMMODITY = 'change-to-common-commodity';

    //退仓计划删除
    public const CHANGE_METHOD_RETURN_PLAN_DELETE = 'return-plan-delete';

    // 大宗弃置
    public const CHANGE_METHOD_BULK_COMMODITY_DISCARD = 'bulk-commodity-discard';

    // 一件代发弃置
    public const CHANGE_METHOD_COMMODITY_DISCARD = 'commodity-discard';

    //异常货物认领
    public const CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED = 'error-commodity-matched';

    //零星上架
    public const CHANGE_METHOD_SCATTERED_PUT_AWAY = 'scattered-put-away';
    public const CHANGE_METHOD_INVENTORY_CHECK = 'inventory-check';

    //清空用户所有产品库存
    public const CHANGE_EMPTY_COMMODITY_STORAGE = 'empty-commodity-storage';

    public const AREA_STACK = 'stack';
    public const AREA_RACK = 'rack';
    public const AREA_BULK = 'bulk';

    public const EVENT_BULK_COMMODITY_STORAGE_CHANGE = 'bulk-commodity-storage-change';
    public const EVENT_COMMODITY_STORAGE_CHANGE = 'commodity-storage-change';
    public const EVENT_BULK_SCATTERED_CHANGE = 'bulk-scattered-change';
    public const EVENT_BULK_STORAGE_CHANGE = 'bulk-storage-change';

    public const MIGRATION = 'migration';
    public const MIGRATE = 'migrate';

    public const METHOD_PUTAWAY = 'putaway';
    public const METHOD_OUTBOUND = 'outbound';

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
        'container_type',
    ];

    protected $hidden = [
        'changeMethod'
    ];

    protected $appends = [
        'human_change_method'
    ];
    private $hideAutoOperationChangeMethod = [
        self::CHANGE_METHOD_WARE_HOUSE_ENTRY,
        self::CHANGE_METHOD_OUTBOUND_ORDER,
        self::CHANGE_METHOD_RETURN_ORDER,
        self::CHANGE_METHOD_RETURN_CLAIM,
        self::CHANGE_METHOD_TO_BULK_COMMODITY,
        self::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY, // 数据库未看到使用
        self::CHANGE_METHOD_BULK_OUTBOUND_ORDER, // 数据库未看到使用
        self::CHANGE_METHOD_RETURN_PLAN_ENTRY,  // 数据库未看到使用
        self::CHANGE_METHOD_RETURN_PLAN_ERROR,  // 数据库未看到使用
        self::CHANGE_METHOD_TO_COMMON_COMMODITY,
        self::CHANGE_METHOD_RETURN_PLAN_DELETE,
        self::CHANGE_METHOD_BULK_COMMODITY_DISCARD,  // 数据库未看到使用
        self::CHANGE_METHOD_SCATTERED_PUT_AWAY,
        self::CHANGE_METHOD_INVENTORY_CHECK,
        self::MIGRATION, // 数据库老数据，可考虑去掉
        self::MIGRATE, // 数据库老数据，可考虑去掉
        self::CHANGE_METHOD_COMMODITY_DISCARD, // 一件代发弃置
    ];

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodityId');
    }

    public function scopeHideAutoOperation($query)
    {
        return $query->whereRaw(sprintf("\"change_method\"||'' in ('%s')", implode("','", $this->hideAutoOperationChangeMethod)));
    }

    public function humanChangeMethod()
    {
        switch ($this->change_method) {
            case static::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                return Helper::trans('inventory-log.human-change-method.scattered-put-away');
            case static::CHANGE_METHOD_WARE_HOUSE_ENTRY:
            case static::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY:
                return Helper::trans('inventory-log.human-change-method.warehouse-entry');
            case static::CHANGE_METHOD_INVENTORY_CHECK:
                return Helper::trans('inventory-log.human-change-method.inventory-check');
            case static::CHANGE_METHOD_RETURN_ORDER:
                return Helper::trans('inventory-log.human-change-method.return-order');
            case static::CHANGE_METHOD_RETURN_CLAIM:
                return Helper::trans('inventory-log.human-change-method.return-claim');
            case static::CHANGE_METHOD_OUTBOUND_ORDER:
                return Helper::trans('inventory-log.human-change-method.outbound-order');
            case static::MIGRATION:
                return Helper::trans('inventory-log.human-change-method.migration');
            case static::CHANGE_METHOD_TO_COMMON_COMMODITY:
                return Helper::trans('inventory-log.human-change-method.to-common-commodity');
            case static::CHANGE_METHOD_TO_BULK_COMMODITY:
                return Helper::trans('inventory-log.human-change-method.to-bulk-commodity');
            case static::CHANGE_METHOD_COMMODITY_DISCARD:
            case static::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                return Helper::trans('inventory-log.human-change-method.commodity-discard');
            default:
                return $this->change_method;
        }
    }

    public function getHumanChangeMethodAttribute()
    {
        return $this->humanChangeMethod();
    }

    public function setRemarkAttribute($value)
    {
        if (is_array($value)) {
            $this->attributes['remark'] = implode(';', $value);
        } else {
            $this->attributes['remark'] = $value;
        }
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        self::observe(UserDisableObserver::class);
        self::created(function ($model) {
            if (TemuSkuMap::where('user_id', $model->user_id)->exists() && in_array($model->warehouse_id, TemuTools::getConfigWarehouseIds())) {
                // 分发库存变动队列
                WarehouseInventoryChangePush::dispatch($model, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:warehouse-inventory-change')->afterCommit();
            }
            if ($model->user_id == SfTools::getSfUserId() && in_array($model->warehouse_id, SfTools::getConfigWarehouseIds())) {
                // 分发顺丰库存变动队列
                SfInventoryChangePush::dispatch($model, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('sf-express:inventory-change')->afterCommit();
            }
        });
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * 大宗小包合并后changeMethod 统一返回
     * @param $changeMethod
     * @return array|string[]
     */
    public static function getCombineAfterChangeMethod($changeMethod): array
    {
        $combineAfterChangeMethod = [
            [self::CHANGE_METHOD_WARE_HOUSE_ENTRY, self::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY],//头程
            [self::CHANGE_METHOD_COMMODITY_DISCARD, self::CHANGE_METHOD_BULK_COMMODITY_DISCARD],//弃置
            [self::CHANGE_METHOD_BULK_OUTBOUND_ORDER, self::CHANGE_METHOD_OUTBOUND_ORDER],//出库单
        ];
        foreach ($combineAfterChangeMethod as $lists) {
            if (in_array($changeMethod, $lists) !== false) {
                return $lists;
            }
        }
        return [];
    }
}
