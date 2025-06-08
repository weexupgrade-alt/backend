<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\HybridPickingOrderJobPicking
 *
 * @package App\Models
 * @property int $id
 * @property int $job_id 作业ID
 * @property int $task_id 子任务ID
 * @property int $eventlog_id 回调日志id
 * @property int|null $tote_id 料箱ID
 * @property string|null $tote_sn 料箱编号
 * @property int|null $bin_id 料格id
 * @property string|null $label_sn 料格编号
 * @property int|null $task_qty 任务数量
 * @property int|null $exec_qty 拣选数量
 * @property string|null $exec_user 完成任务的用户
 * @property string|null $exec_date 完成的日期
 * @property string|null $exec_robot 完成任务的机器人
 * @property string $task_location 仓库位置
 * @property string|null $exception_code 拣选异常代码
 * @property string|null $exception_reason CODE为SHORT时额外参数
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Models\HybridPickingOrderJob|null $job
 */
class HybridPickingOrderJobPicking extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'job_id',
        'task_id',
        'eventlog_id',
        'tote_id',
        'tote_sn',
        'bin_id',
        'label_sn',
        'task_qty',
        'exec_qty',
        'exec_user',
        'exec_date',
        'exec_robot',
        'task_location',
        'exception_code',
        'exception_reason',
    ];

    public function job()
    {
        return $this->belongsTo(HybridPickingOrderJob::class, 'job_id');
    }
}
