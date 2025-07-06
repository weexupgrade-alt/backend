<?php

namespace App\Models;

use App\Commodity;
use App\Helper;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\WarehouseStorageTransferLogs
 *
 * @property int $id
 * @property int $from_warehouses_storages_id 来源储位ID
 * @property int $to_warehouses_storages_id 目标储位ID
 * @property int $from_container_id 来源储位序号
 * @property int $to_container_id 目标储位序号
 * @property string $from_storage_area 来源储位区域
 * @property string $to_storage_area 目标储位区域
 * @property int $warehouse_id 仓库ID
 * @property int $commodity_id 商品ID
 * @property int $count 转移数量
 * @property int $batch_id 批次ID
 * @property int $user_id 用户ID
 * @property string $source 来源
 * @property int $source_id 来源ID
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class WarehouseStorageTransferLogs extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $guarded = [];

    protected $appends = ['source_name'];

    // 在这里新增一个和 Commodity 的关联，本模型的 commodity_id 是 Commodity 的id
    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public function getSourceNameAttribute()
    {
        switch ($this->source) {
            case WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER:
                return Helper::trans('warehouse-storage-transfer.soure_name.transfer');
            default:
                return Helper::trans('warehouse-storage-transfer.soure_name.other');
        }
    }
}
