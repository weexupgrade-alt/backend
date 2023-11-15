<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Services\Robot\RobotOrderJobService;
use App\Traits\HasSnowflakePrimary;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Database\Eloquent\InvalidCastException;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

/**
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\RobotOrderJobTask[] $tasks.
 * @property int $id
 * @property string $state
 * @property \App\Models\Robot $robot
 * @property \App\Models\RobotTote $tote
 * @package App\Models
 */
class RobotOrderJob extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    public const STATE_CREATED = 'CREATED'; // 已创建
    public const STATE_SENDING = 'SENDING'; // 推送中
    public const STATE_REJECT = 'REJECT'; // 已拒绝
    public const STATE_ACCEPT = 'ACCEPT'; // 已接受
    public const STATE_PROCESSING = 'PROCESSING'; // 处理中
    public const STATE_HOLDING = 'HOLDING'; // 申请暂停中
    public const STATE_HOLD = 'HOLD'; // 已暂停
    public const STATE_HELD_RELEASING = 'HELD_RELEASING'; // 释放暂停中（恢复到 PROCESSING）
    public const STATE_CANCELING_FROM_ACCEPT = 'CANCELING_FROM_ACCEPT'; // 从 ACCEPT 状态取消中
    public const STATE_CANCELING_FROM_HOLD = 'CANCELING_FROM_HOLD'; // 从 HOLD 状态取消中
    public const STATE_CANCELING_FROM_PROCESSING = 'CANCELING_FROM_PROCESSING'; // 从 PROCESSING 取消中
    public const STATE_CANCELED = 'CANCELED'; // 已取消
    public const STATE_UPDATING = 'UPDATING'; // 更新中
    public const STATE_COMPLETED = 'COMPLETED'; // 已完成
    public const STATE_FAILED = 'FAILED'; // 失败

    public const JOB_METHOD_STANDARD = 'STANDARD';
    public const JOB_METHOD_SINGLE = 'SINGLE';

    protected $fillable = [
        'warehouse_id',
        'admin_id',
        'robot_id',
        'batch_id',
        'tote_id',
        'tote_sn',
        'state',
        'job_date',
        'job_method',
        'job_priority',
        'job_priority_group',
        'next_work_area',
        'single_unit',
    ];

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_SENDING,
            self::STATE_REJECT,
            self::STATE_ACCEPT,
            self::STATE_PROCESSING,
            self::STATE_HOLDING,
            self::STATE_HOLD,
            self::STATE_HELD_RELEASING,
            self::STATE_COMPLETED,
            self::STATE_FAILED,
            self::STATE_CANCELING_FROM_ACCEPT,
            self::STATE_CANCELING_FROM_HOLD,
            self::STATE_CANCELING_FROM_PROCESSING,
            self::STATE_CANCELED,
            self::STATE_UPDATING
        ];
    }
    public static function getJobMethods()
    {
        return [
            self::JOB_METHOD_STANDARD,
            self::JOB_METHOD_SINGLE,
        ];
    }

    public function tasks()
    {
        return $this->hasMany(RobotOrderJobTask::class, 'job_id');
    }

    public function tote()
    {
        return $this->belongsTo(RobotTote::class, 'tote_id');
    }

    public function robot()
    {
        return $this->belongsTo(Robot::class, 'robot_id');
    }

    /**
     * 新建作业
     * @param bool $isHold
     * @return void
     * @throws GuzzleException
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function new(bool $isHold = false)
    {
        $robotOrderJobService = new RobotOrderJobService();
        if ($isHold) {
            $res = $robotOrderJobService->newHold($this);
        } else {
            $res = $robotOrderJobService->new($this);
        }

        if (isset($res['Code']) && 200 == $res['Code']) {
            $this->state = $isHold ? RobotOrderJob::STATE_HOLDING : RobotOrderJob::STATE_SENDING;
            $this->save();
        }
    }

    /**
     * 暂停作业
     * @return void
     * @throws GuzzleException
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function hold()
    {
        $robotOrderJobService = new RobotOrderJobService();

        $res = $robotOrderJobService->hold($this);
        if (isset($res['Code']) && 200 == $res['Code']) {
            $this->state = RobotOrderJob::STATE_HOLDING;
            $this->save();
        }
    }

    /**
     * 释放暂停作业
     * @return void
     * @throws GuzzleException
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function holdRelease()
    {
        $robotOrderJobService = new RobotOrderJobService();

        $res = $robotOrderJobService->holdRelease($this);
        if (isset($res['Code']) && 200 == $res['Code']) {
            $this->state = RobotOrderJob::STATE_HELD_RELEASING;
            $this->save();
        }
    }

    /**
     * 取消作业
     * @return void
     * @throws GuzzleException
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function cancel()
    {
        $robotOrderJobService = new RobotOrderJobService();

        $res = $robotOrderJobService->cancel($this);
        if (isset($res['Code']) && 200 == $res['Code']) {
            if (RobotOrderJob::STATE_HOLD == $this->state) {
                $this->state = RobotOrderJob::STATE_CANCELING_FROM_HOLD;
            } elseif (RobotOrderJob::STATE_PROCESSING == $this->state) {
                $this->state = RobotOrderJob::STATE_CANCELING_FROM_PROCESSING;
            } elseif (RobotOrderJob::STATE_ACCEPT == $this->state) {
                $this->state = RobotOrderJob::STATE_CANCELING_FROM_ACCEPT;
            }
            $this->save();
        }
    }

    /**
     * 更新作业
     * @return void
     * @throws GuzzleException
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function updateRobotJob()
    {
        $robotOrderJobService = new RobotOrderJobService();

        $res = $robotOrderJobService->update($this);
        if (isset($res['Code']) && 200 == $res['Code']) {
            $this->state = RobotOrderJob::STATE_UPDATING;
            $this->save();
        }
    }

    /**
     * 料箱重复
     * @return void
     * @throws GuzzleException
     * @throws LogicException
     */
    public function dupTote()
    {
        $robotOrderJobService = new RobotOrderJobService();
        $robotOrderJobService->dupTote($this);
    }
}
