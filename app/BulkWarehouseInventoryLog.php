<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\App;
use InvalidArgumentException;

/**
 * @property array<string,mixed> $meta
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $add_quantity
 * @property int $deduce_quantity
 * @property int $before_quantity
 * @property int $after_quantity
 * @property int $entry_id
 * @property int $order_id
 * @property string $order_no
 * @property string $entry_no
 * @property string $request_id
 * @property BulkCommodity $commodity|null
 */
class BulkWarehouseInventoryLog extends ModelLog
{
    use HasSnowflakePrimary;

    protected $table = 'v2_warehouse_inventory_logs';

    protected $casts = [
        'meta' => 'array',
    ];

    protected $hidden = [
        'changeMethod'
    ];

    protected $appends = [
        'human_change_method'
    ];

    public function logable()
    {
        return $this->morphTo();
    }

    public static function build($params)
    {
        $log = new self();

        foreach ($params as $key => $val) {
            $log->$key = $val;
        }
        return $log;
    }

    public function getTypeAttribute()
    {
        if (!isset($this->attributes['type'])) {
            return null;
        }

        if (in_array($this->attributes['type'], ['fba', 'vc', 've'])) {
            return strtoupper($this->attributes['type']);
        }

        if ($this->attributes['type'] == 'wayfair') {
            return 'Wayfair';
        }
        return $this->attributes['type'];
    }

    public function getBeforeQuantityAttribute()
    {
        if ($this->attributes['before_quantity'] == 0 && $this->attributes['after_quantity'] == 0) {
            return 'N/A';
        }
        return $this->attributes['before_quantity'];
    }

    public function getAfterQuantityAttribute()
    {
        if ($this->attributes['before_quantity'] == 0 && $this->attributes['after_quantity'] == 0) {
            return 'N/A';
        }
        return $this->attributes['after_quantity'];
    }

    /**
     * 找到该商品的上一条出入库记录
     * @return WarehouseInventoryLog|BulkWarehouseInventoryLog|null
     */
    public function getPreviousRecord()
    {
        return self::where('commodity_id', $this->commodity_id)
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE,
            ])
            ->where('warehouse_id', $this->warehouse_id)
            ->where('id', '<', $this->id)
            ->latest('id')->first();
    }

    public static function boot()
    {
        parent::boot();
        self::observe(UserDisableObserver::class);
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new DataTypeScope());
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     * 所属仓库
     */
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * 通过 container_id 关联查询对应的 join_container_id 储位编号
     * @return mixed
     * @throws InvalidArgumentException
     */
    public function rawContainer()
    {
        $container = $this->container;
        // 将返回的 container 内容替换为 join_container_id
        // container_id 不是 json 格式，有值时进行替换
        if (!empty($this->container_id) && !is_array(json_decode($this->container_id, true))) {
            // 过滤空值和非数字的值
            $containerIdArray = array_filter(explode(',', $this->container_id), function ($value) {
                return !empty($value) && is_numeric($value);
            });

            // 过滤后个数大于 0 时进行替换
            if (count($containerIdArray) > 0) {
                $containerIds = BulkWarehouseStorage::query()
                    ->whereIn('id', $containerIdArray)
                    ->orderBy('created_at')
                    ->get()
                    ->pluck('join_container_id');

                if (count($containerIds) > 0) {
                    $container = implode(',', array_values($containerIds->toArray()));
                }
            }
        }
        return $container;
    }

    public function humanChangeMethod()
    {
        $isChinese = App::getLocale() == 'zh_CN';

        switch ($this->change_method) {
            case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY:
                $changeMethod =  $isChinese ? '小转大' : 'CHANGE TO BULK COMMODITY';
                break;
            case InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                $name = $this->add_quantity > 0 ? '零星上架' : '零星下架';
                $changeMethod = $isChinese ? $name : 'BULK SCATTER PUTAWAY';
                break;
            case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY:
                $changeMethod = $isChinese ? '大转小' : 'CHANGE TO COMMON COMMODITY';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY:
                $changeMethod = $isChinese ? '头程入库' : 'BULK WAREHOUSE ENTRY';
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY:
                $changeMethod = $isChinese ? '退仓入库' : 'RETURN PLAN ENTRY';
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE:
                $changeMethod = $isChinese ? '退仓计划删除' : 'RETURN PLAN DELETE';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                $changeMethod = $isChinese ? '弃置' : 'BULK COMMODITY DISCARD';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER:
                $changeMethod =  $isChinese ? '出库' : 'BULK OUTBOUND ORDER';
                $changeMethod .= '(' . $this->order_type . ')';
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR:
                $changeMethod = $isChinese ? '换标' : 'BULK COMMODITY CHANGE BARCODE';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED:
                $changeMethod = $isChinese ? '异常货物认领' : 'ERROR COMMODITY MATCHED';
                break;
            default:
                $changeMethod = $this->change_method;
        }

        return $changeMethod;
    }

    public function getHumanChangeMethodAttribute()
    {
        return $this->humanChangeMethod();
    }

    /**
     * 大宗商品
     * @return BelongsTo
     */
    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id')->withTrashed();
    }

    /**
     *  获取商品名称
     * @return mixed
     */
    public function getCommodityNameAttribute()
    {
        return $this->commodity ? $this->commodity->getDeclareNameAttribute() : null; /** @phpstan-ignore-line */
    }

    /**
     * 获取商品条码
     * @return mixed
     */
    public function getCommodityBarcodeAttribute()
    {
        return $this->commodity ? $this->commodity->barCode : null; /** @phpstan-ignore-line */
    }
}
