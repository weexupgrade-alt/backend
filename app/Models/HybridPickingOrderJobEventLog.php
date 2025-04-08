<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

/**
 * App\Models\HybridPickingOrderJobEventLog
 *
 * @property int $id
 * @property int $jobable_id 关联任务/子任务ID
 * @property string $jobable_type 关联任务/子任务类型
 * @property string $event_name 事件名称
 * @property string|null $event_info 事件信息
 * @property string|null $request_id 请求ID
 * @property string $originator 事件发起方
 * @property array $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $event_result 事件结果
 * @property bool $is_exception 是否异常
 * @property string|null $exception_code 异常编号
 * @property string|null $exception_reason 异常原因
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Model|\Eloquent $jobable
 */
class HybridPickingOrderJobEventLog extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $casts = [
        'meta'          => 'json',
        'is_exception'  => 'boolean',
    ];

    protected $fillable = [
        'jobable_id',
        'jobable_type',
        'event_name',
        'event_info',
        'request_id',
        'originator',
        'meta',
        'event_result',
        'is_exception',
        'exception_code',
        'exception_reason',
    ];

    /**
     * 表单验证字段中文对照表
     * @var string[]
     */
    public static $validationAttributes = [
        'jobable_id'        => '作业id',
        'jobable_type'      => '作业类型',
        'event_name'        => '事件名称',
        'event_info'        => '事件信息',
        'request_id'        => '请求id',
        'originator'        => '发起方',
        'meta'              => '请求/回调信息',
        'event_result'      => '事件结果',
        'is_exception'      => '是否异常',
        'exception_code'    => '异常编号',
        'exception_reason'  => '异常原因',
        'created_at'        => '创建时间',
    ];

    public const EXCEPTION_TIME_OUT         = 'TIMEOUT';
    public const EXCEPTION_JOB_NOT_FOUND    = 'JOB-NOT-FOUND';
    public const EXCEPTION_UNKNOWN_EVENT    = 'UNKNOWN-EVENT';
    public const EXCEPTION_ROBOT_NOT_FOUND  = 'ROBOT-NOT-FOUND';
    public const EXCEPTION_TOTE_NOT_FOUND   = 'TOTE-NOT-FOUND';
    public const EXCEPTION_DUP_TOTE         = 'DUP-TOTE';
    public const EXCEPTION_SHORT            = 'SHORT';
    public const EXCEPTION_TOTEFULL         = 'TOTEFULL';

    /**
     * 获取 job 对象
     * @return MorphTo
     */
    public function jobable()
    {
        return $this->morphTo();
    }

    public function getJob()
    {
        $jobClass = $this->getRawOriginal('jobable_type');
        /** @psalm-suppress UndefinedClass */
        return $jobClass::withTrashed()->find($this->jobable_id);
    }

    public function getJobableTypeAttribute($value)
    {
        if (HybridPickingOrderJob::class == $value) {
            return 'hybridPickingOrderJob';
        } else {
            return $value;
        }
    }
}
