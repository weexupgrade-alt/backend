<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * 包材库存记录
 * - 以包材 + 仓库为唯一维度维护库存数量
 */
class PackingMaterialStock extends AppModel implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = [
        'packing_material_id',
        'warehouse_id',
        'quantity',
    ];

    /**
     * 关联包材
     */
    public function material()
    {
        return $this->belongsTo(PackingMaterial::class, 'packing_material_id');
    }

    /**
     * 关联仓库
     */
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
