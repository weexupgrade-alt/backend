<?php

namespace App;

use App\Services\BackendTask\BackendTaskService;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class BackendTask extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    CONST STATUS_INIT = 200;
    CONST STATUS_PROCESSING = 300;
    CONST STATUS_ENDED = 500;

    CONST TARGET_STATUS_FAILED = 100;
    CONST TARGET_STATUS_INIT = 200;
    CONST TARGET_STATUS_ENDED = 500;

    protected static $statuses = [
        self::STATUS_INIT => ['name' => '等待中'],
        self::STATUS_PROCESSING => ['name' => '执行中'],
        self::STATUS_ENDED => ['name' => '已结束'],
    ];

    protected $table = 'backend_task';

    protected $casts = [
        'targets' => 'array',
        'params' => 'array',
        'failed_ids' => 'array',
    ];

    public static function activeStatusList()
    {
        return [
            BackendTask::STATUS_INIT,
            BackendTask::STATUS_PROCESSING,
        ];
    }

    public static function showListsQuery($user)
    {
        $now = Carbon::now();
        $activeStatusList = BackendTask::activeStatusList();
        $selects = static::decoratedSelects();

        $query = BackendTask::query()->select($selects);
        $query->where('user_id', $user->id)
            ->where('user_type', $user->getMorphClass());
        $query->where(function ($_query) use ($activeStatusList, $now) {
            $_query->whereIn('status', $activeStatusList)
                ->orWhere('created_at', '>', Carbon::parse($now)->subSeconds(3600*3));
        });

        $tasksQuery = $query->orderBy('status', 'asc')
            ->orderBy('created_at', 'desc');

        return $tasksQuery;
    }

    protected static function decoratedSelects()
    {
        $selects = ['id', 'type', 'status', 'user_type', 'user_id', 'progress_total', 'progress_current',
            'succeed_num', 'failed_ids', 'started_at', 'ended_at', 'created_at'];
        return $selects;
    }

    public static function decorateTask(BackendTask $task)
    {
        $task->setAppends([
            'name',
            'status_name',
            'failed_num',
        ]);
        $task->setHidden([
            'targets',
            'params',
            'failed_ids',
        ]);
    }

    public function getNameAttribute()
    {
        $typeConf = BackendTaskService::types($this->type);
        return $typeConf['name'];
    }

    public function getStatusNameAttribute()
    {
        return static::$statuses[$this->status]['name'];
    }

    public function getFailedNumAttribute()
    {
        return count($this->failed_ids);
    }

    /*public static function decoratedTask(BackendTask $task)
    {
        $ret = [];
        $ret['type'] = $task->type;
        $ret['name'] = static::decoratedName($task);
        $ret['status'] = $task->status;
        $ret['statusName'] = static::$statuses[$task->status]['name'];
        $ret['user_id'] = $task->user_id;
        $ret['progress_total'] = $task->progress_total;
        $ret['progress_current'] = $task->progress_current;
        $ret['succeed_num'] = $task->succeed_num;
        $ret['failed_num'] = count($task->failed_ids);
        $ret['created_at'] = $task->created_at;
        $ret['started_at'] = $task->started_at;
        $ret['ended_at'] = $task->ended_at;

        return $ret;
    }*/

}
