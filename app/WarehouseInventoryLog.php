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
        return $this->belongsTo(Commodity::class, 'commodity_id');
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
}
