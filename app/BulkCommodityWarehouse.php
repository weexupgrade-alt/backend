<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Services\BusinessEvents\BusinessEventsInventory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property BulkCommodity $commodity
 */
class BulkCommodityWarehouse extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public $cacheFor = 0;
    protected static $flushCacheOnUpdate = true;

    protected $fillable = [
        'id',
        'commodity_id',
        'warehouse_id',
        'total_mounted_count',
        'sorting_count'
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
        return $this->belongsTo(BulkCommodity::class);
    }

    public static function boot()
    {
        parent::boot();

        self::updated(function (BulkCommodityWarehouse $model) {
            if ($model->total_mounted_count > $model->getOriginal('total_mounted_count')) {
                Helper::writeLog('inventory', 'dispatch by BulkCommodityWarehouse update:' . $model->id . '|' . $model->commodity_id);
                BusinessEventsInventory::availableIncreaseEvent($model->commodity->user_id, $model->warehouse_id, $model->commodity_id, BulkOutboundOrder::class);
            }
        });
    }
}
