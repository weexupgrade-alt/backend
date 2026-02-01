<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use App\Models\HybridPickingWall;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use App\Models\HybridPickingOrderJob;

/**
 * App\Models\HybridPickingWallCell
 *
 * @package App\Models
 * @property int $id
 * @property int $wall_id 分拣墙ID
 * @property int $warehouse_id 仓库ID
 * @property string $name 分拣墙名称
 * @property int|null $current_job_id 当前绑定的混合拣货作业
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Models\HybridPickingOrderJob|null $job
 * @property-read \App\Models\HybridPickingWall|null $wall

 */
class HybridPickingWallCell extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'wall_id',
        'warehouse_id',
        'name',
        'current_job_id'
    ];

    public function job()
    {
        return $this->belongsTo(HybridPickingOrderJob::class, 'current_job_id');
    }

    public function release()
    {
        $this->current_job_id = null;
        $this->save();
        $this->wall->release();
    }

    public function wall()
    {
        return $this->belongsTo(HybridPickingWall::class, 'wall_id');
    }
}
