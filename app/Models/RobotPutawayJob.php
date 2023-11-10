<?php

namespace App\Models;

use App\Traits\StateMachine;
use Illuminate\Support\Facades\DB;
use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Robot\RobotPutawayService;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotPutawayJob extends Model implements Auditable
{
    use StateMachine;
    use AuditableTrait;
    use HasSnowflakePrimary;

    public const STATE_CREATED = 'CREATED';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';

    protected $fillable = [
        'warehouse_id',
        'admin_id',
        'tote_id',
        'stocktake_id',
        'license_plate',
        'job_date'
    ];
    protected static function booted()
    {
        static::creating(
            function ($model) {
                if (empty($model->license_plate)) {
                    $tote = RobotTote::find($model->tote_id);
                    if (!$tote) {
                        throw new LogicException("没有找到料箱");
                    }
                    $model->license_plate = $tote->tote_sn;
                }
            }
        );
    }

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_PROCESSING,
            self::STATE_COMPLETED,
            self::STATE_FAILED,
            self::STATE_CANCELED
        ];
    }
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = self::getStateLists();
        $events = [
        [
            'name' => 'confirm' ,
            'from' => self::STATE_CREATED,
            'to' => self::STATE_PROCESSING,
        ],
        [
            'name' => 'complete',
            'from' => self::STATE_PROCESSING,
            'to' => self::STATE_COMPLETED,
        ],
        [
            'name' => 'fail',
            'from' => [self::STATE_PROCESSING,self::STATE_CREATED],
            'to' => self::STATE_FAILED,
        ],
        [
            'name' => 'cancel' ,
            'from' => [self::STATE_PROCESSING,self::STATE_CREATED],
            'to' => self::STATE_CANCELED,
        ],
        ];
        $this->createMachine($states, self::STATE_CREATED, $events);
    }

    public function confirmJob()
    {
        $service = new RobotPutawayService();
        $service->new($this);
        DB::transaction(function () {
            $this->tasks->each(function ($task) {
                $task->runEvent('confirm');
            });
            $this->runEvent('confirm');
        });
    }

    public function cancelJob()
    {
        $service = new RobotPutawayService();
        $service->cancel($this);
    }

    public function rejectJob(string $reason)
    {
        $service = new RobotPutawayService();
        $service->reject($this, $reason);
    }

    public function tasks()
    {
        return $this->hasMany(RobotPutawayJobTask::class, 'job_id');
    }
    public function robot()
    {
        return $this->hasOne(Robot::class, 'id', 'robot_id');
    }
    public function tote()
    {
        return $this->hasOne(RobotTote::class, 'id', 'tote_id');
    }
}
