<?php

namespace App;

use App\Services\DataType\DataTypeSelector;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $add_quantity
 * @property int $deduce_quantity
 * @property int $before_quantity
 * @property int $after_quantity
 * @property string $request_id
 * @property string $remark
 * @property array<string,mixed> $meta
 */
class WarehouseInventoryLog extends InventoryLog
{
    protected $table = 'v2_warehouse_inventory_logs';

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
        'data_type',
        'container_type',
        'event',
    ];

    protected $hidden = [
        'change_method'
    ];

    protected $casts = [
        'meta' => 'array',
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
                'label' => '储位',
                'name' => 'containerId',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
              ],
            self::filterDate('更新时间'),
            [
              'label' => '类型',
              'name' => 'queryType',
              'type' => 'select',
              'clearable' => true,
              'options' => [
                [
                    'label' => '入库',
                    'value' => 'in',
                ],
                [
                    'label' => '出库',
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
     * 找到该商品的上一条出入库记录
     * @return WarehouseInventoryLog|BulkWarehouseInventoryLog|null
     */
    public function getPreviousRecord()
    {
        return self::where('commodity_id', $this->commodity_id)
            ->where('warehouse_id', $this->warehouse_id)
            ->where('id', '<', $this->id)
            ->latest('id')->first();
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new DataTypeScope());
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
                $containerIds = WarehousesStorage::query()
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
