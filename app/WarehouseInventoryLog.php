<?php

namespace App;

use App\Helper;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\App;

/**
 * App\WarehouseInventoryLog
 *
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $add_quantity
 * @property int $deduce_quantity
 * @property int $before_quantity
 * @property int $after_quantity
 * @property string $request_id
 * @property string $remark
 * @property array<string,mixed> $meta
 * @property int $id
 * @property string|null $logable_type 日志对应类的类型
 * @property string|null $logable_id 日志对应类的id
 * @property string|null $event 事件
 * @property string|null $change_method
 * @property mixed $commodity_name 产品名称
 * @property mixed $commodity_barcode 产品条码
 * @property string|null $container_id 储位编号
 * @property string|null $container 储位编号
 * @property int|null $order_id 订单id
 * @property string|null $order_no 订单编号
 * @property int|null $entry_id 头程id
 * @property string|null $entry_no 头程编号
 * @property int|null $user_id 用户id
 * @property string|null $order_type 订单类型
 * @property string|null $storage_area_old 老的储位区域
 * @property string|null $total_quantity 总的数量
 * @property int|null $before_maxcount 之前最大容量
 * @property int|null $after_maxcount 之后最大容量
 * @property string|null $storage_area 储位区域
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string $container_type 储位类型：default 和区域保持一致，tray 卡板区
 * @property-read \App\Commodity|null $commodity
 * @property-read mixed $human_change_method
 */
class WarehouseInventoryLog extends InventoryLog
{
    // 定义零星上架 + 和 零星上架- 字典
    public const SCATTERED_PUT_AWAY_ADD = 'scattered-put-away-add';
    public const SCATTERED_PUT_AWAY_SUB = 'scattered-put-away-sub';
    // 库存调整回调状态码
    public const CHANGE_METHOD_SCATTERED_PUT_CODE = 40;
    //protected $table = 'v2_warehouse_inventory_logs';

    protected $fillable = [
        'storage_area',
        'change_method',
        'before_quantity',
        'after_quantity',
        'add_quantity',
        'deduce_quantity',
        'container_id',
        'container',
        'commodity_id',
        'remark',
        'total_quantity',
        'warehouse_id',
        'user_id',
        'request_id',
        'container_type',
        'event',
        'meta',
        'before_maxcount',
        'after_maxcount',
        'order_id',
        'order_no',
        'order_type',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    protected $hidden = [
        'change_method'
    ];

    protected $appends = [
        'human_change_method'
    ];

    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'queryUserId',
            ],
            [
                'type' => 'tag',
                'label' => 'SKU',
                'name' => 'multiSkuOrBarCode',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => Helper::trans('warehouse-inventory-log.get-filters.container'),
                'name' => 'containerId',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            self::filterDate(Helper::trans('warehouse-inventory-log.get-filters.update-time')),
            [
                'label' => Helper::trans('warehouse-inventory-log.get-filters.type'),
                'name' => 'queryType',
                'type' => 'select',
                'clearable' => true,
                'options' => [
                    [
                        'label' => Helper::trans('warehouse-inventory-log.get-filters.in'),
                        'value' => 'in',
                    ],
                    [
                        'label' => Helper::trans('warehouse-inventory-log.get-filters.out'),
                        // @codingStandardsIgnoreLine
                        'value' => '出库',
                    ]
                ],
            ]
        ];
    }

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class, 'commodity_id')->withTrashed();
    }

    /**
     *  获取商品名称
     * @return mixed
     */
    public function getCommodityNameAttribute()
    {
        return $this->commodity ? $this->commodity->getDeclareNameAttribute() : null;
    }

    /**
     * 获取商品条码
     * @return mixed
     */
    public function getCommodityBarcodeAttribute()
    {
        return $this->commodity ? $this->commodity->barCode : null;
    }


    public static function build($params)
    {
        $log = new self();

        foreach ($params as $key => $val) {
            $log->$key = $val;
        }
        return $log;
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


    public function humanChangeMethod()
    {

        switch ($this->change_method) {
            //原小包
            case static::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                $changeMethod = $this->add_quantity > 0 ? Helper::trans('warehouse-inventory-log.human-change-method.scattered-put-away-add') : Helper::trans('warehouse-inventory-log.human-change-method.scattered-put-away-sub');
                break;
            case static::CHANGE_METHOD_WARE_HOUSE_ENTRY:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.warehouse-entry');
                break;
            case static::CHANGE_METHOD_INVENTORY_CHECK:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.inventory-check');
                break;
            case static::CHANGE_METHOD_RETURN_ORDER:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.return-order');
                break;
            case static::CHANGE_METHOD_RETURN_CLAIM:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.return-claim');
                break;
            case static::CHANGE_METHOD_OUTBOUND_ORDER:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.outbound-order');
                break;
            case static::MIGRATION:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.migration');
                break;
            case static::CHANGE_METHOD_TO_COMMON_COMMODITY:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.to-common-commodity');
                break;
            case static::CHANGE_METHOD_TO_BULK_COMMODITY:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.to-bulk-commodity');
                break;
            case static::CHANGE_METHOD_COMMODITY_DISCARD:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.commodity-discard');
                break;
            //原大宗
            case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.to-bulk-commodity');
                break;
            case InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                $changeMethod = $this->add_quantity > 0 ? Helper::trans('warehouse-inventory-log.human-change-method.scattered-put-away-add') : Helper::trans('warehouse-inventory-log.human-change-method.scattered-put-away-sub');
                break;
            case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.to-common-commodity');
                break;
            case InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.bulk-warehouse-entry');
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.return-plan-entry');
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.return-plan-delete');
                break;
            case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.commodity-discard');
                break;
            case InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.outbound-order');
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.return-plan-error');
                break;
            case InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.bulk-return-error-matched');
                break;
            case InventoryLog::CHANGE_EMPTY_COMMODITY_STORAGE:
                $changeMethod = Helper::trans('warehouse-inventory-log.human-change-method.empty-commodity-storage');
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
     * 找到该商品的上一条出入库记录
     * @return WarehouseInventoryLog|null
     */
    public function getPreviousRecord()
    {
        return self::where('commodity_id', $this->commodity_id)
            ->whereIn('event', [
                //大宗
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE,
                //小包
                InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
            ])
            ->where('warehouse_id', $this->warehouse_id)
            ->where('id', '<', $this->id)
            ->latest('id')->first();
    }


    /**
     * 通过 container_id 关联查询对应的 join_container_id 储位编号
     * @return mixed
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
                $containerIds = WarehouseStorage::query()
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
}
