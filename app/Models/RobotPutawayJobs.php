<?php

namespace App\Models;

use App\AdminUser;
use App\Traits\StateMachine;
use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotPutawayJobs extends Model implements Auditable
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
        'robot_id',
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
                    $tote = RobotTotes::find($model->tote_id);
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
            'name' => 'submit' ,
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

    public function tasks()
    {
        return $this->hasMany(RobotPutawayJobTasks::class, 'job_id');
    }
    public function tote()
    {
        return $this->hasOne(RobotTotes::class, 'tote_id');
    }
    public function robot()
    {
        return $this->hasOne(Robots::class, 'robot_id');
    }

    public function adminUser()
    {
        return $this->belongsTo(AdminUser::class, 'admin_id');
    }
}
