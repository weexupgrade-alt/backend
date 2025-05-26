<?php

namespace App\Models\Acl;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class WarehouseCommodity extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'warehouse_id',
        'commodity_id',
    ];

    /**
     * 创建或更新仓库-产品关联关系
     * @param int $warehouseId
     * @param int $commodityId
     * @return void
     */
    public static function createWarehouseCommodityRelation(int $warehouseId, int $commodityId)
    {
        self::updateOrCreate(
            // 查询条件
            [
                'warehouse_id' => $warehouseId,
                'commodity_id' => $commodityId,
            ],
            // 更新或创建的数据
            [
                'warehouse_id' => $warehouseId,
                'commodity_id' => $commodityId,
            ]
        );
    }
}
