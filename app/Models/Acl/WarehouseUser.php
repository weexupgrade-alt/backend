<?php

namespace App\Models\Acl;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class WarehouseUser extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'warehouse_id',
        'user_id',
    ];

    /**
     * 创建或更新仓库-客户关联关系
     * @param int $warehouseId
     * @param int $userId
     * @return void
     */
    public static function createWarehouseUserRelation(int $warehouseId, int $userId)
    {
        self::updateOrCreate(
            // 查询条件
            [
                'warehouse_id' => $warehouseId,
                'user_id' => $userId,
            ],
            // 更新或创建的数据
            [
                'warehouse_id' => $warehouseId,
                'user_id' => $userId,
            ]
        );
    }
}
