<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BulkCommodityWarehouse extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'id',
        'commodity_id',
        'warehouse_id',
        'storage_count',
    ];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class);
    }

    /**
     * 通过 仓库id / 产品id 找到其对应的记录
     * @param $warehouse_id
     * @param $commodity_id
     */
    public static function getOne($warehouse_id, $commodity_id)
    {
        return self::where("warehouse_id", $warehouse_id)->where("commodity_id", $commodity_id)->first();
    }
}
