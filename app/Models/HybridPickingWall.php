<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use App\Models\RobotTote;

/**
 * App\Models\HybridPickingWall
 *
 * @package App\Models
 * @property int $id
 * @property int $warehouse_id 仓库ID
 * @property string $name 分拣墙名称
 * @property int|null $current_tote_id 当前绑定的料箱
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Models\RobotTote|null $tote
 */
class HybridPickingWall extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'warehouse_id',
        'name',
        'current_tote_id'
    ];

    public function tote()
    {
        return $this->belongsTo(RobotTote::class, 'current_tote_id');
    }

    public function release()
    {
        // 检查所有 cell 的 current_job_id 是否都为 null
        $allJobsReleased = $this->cells()
            ->whereNotNull('current_job_id')
            ->doesntExist();

        // 如果所有 job_id 都为 null，则清除 tote_id
        if ($allJobsReleased) {
            $this->current_tote_id = null;
            $this->save();
        }
    }

    public function cells()
    {
        return $this->hasMany(HybridPickingWallCell::class, 'wall_id');
    }
}
