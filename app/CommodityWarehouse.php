<?php

namespace App;

use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $total_mounted_count
 * @property string $storage_area
 * @property int $warehouse_id
 * @property int $commodity_id
 */
class CommodityWarehouse extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    //protected $table = 'v2_commodity_warehouses';

    protected $fillable = [
        'id',
        'commodity_id',
        'warehouse_id',
        'sorting_count',
        'data_type',
        'total_mounted_count',
        'storage_area',
    ];

    public static function getFilters()
    {
        return [
            AppModel::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'userId',
            ],
            [
                'type' => 'tag',
                'label' => 'barCode',
                'name' => 'barCode',
            ],
            [
                'type' => 'select',
                'label' => 'category',
                'name' => 'categoryId',
                'options' => 'models.commodities.enums.categories',
            ],
            [
                'type' => 'text',
                'label' => 'name',
                'name' => 'name',
            ],
            [
                'type' => 'select',
                'label' => '是否启用',
                'name' => 'isEnabled',
                'options' => 'enums.bool'
            ]
        ];
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public static function boot(): void
    {
        parent::boot();
        // 注册观察者用来处理 创建数据时候的 data_type
        self::observe(CreateDataTypeObserver::class);
    }

    protected static function booted(): void
    {
//        static::addGlobalScope(new DataTypeScope());
    }
}
