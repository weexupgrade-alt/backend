<?php

namespace App;

use App\Helper;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\CommodityWarehouse
 *
 * @property int $total_mounted_count
 * @property string $storage_area  发货区域
 * @property int $warehouse_id
 * @property int $commodity_id
 * @property Commodity $commodity
 * @property int $id
 * @property int $sorting_count 对应仓库下的总锁定库存数
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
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
                'label' => Helper::trans('commodity-warehouse.get-filters.is-enabled'),
                'name' => 'isEnabled',
                'options' => 'enums.bool'
            ]
        ];
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // , 请求批次uuid,操作人名称，操作人角色名
        return [
            sprintf("%s-%s-%s", $this->warehouse_id, $this->storage_area, ""),//仓库id-区域-储位号
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public static function boot(): void
    {
        parent::boot();
    }
}
