<?php

namespace App\Services\BackendTask;

use App\BackendTask;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\BackendTaskProcessJob;
use App\User;
use Carbon\Carbon;

abstract class BackendTaskService
{
    public static $logFile = 'backend_task';

    public static $maxTargetsNum = 3000;

    protected static $types = [];

    protected static $type;

    protected static $userType = User::class;

    /**
     * @var BackendTask
     */
    protected $model;

    protected static function types()
    {
        if(empty(static::$types)) {
            static::$types = config('backend_task.types');
        }
        return static::$types;
    }

    public static function lists($userId)
    {
        $statusList = [
            BackendTask::STATUS_INIT,
            BackendTask::STATUS_PROCESSING,
        ];
        $ret = BackendTask::query()
            ->where('user_id', $userId)
            ->whereIn('status', $statusList)
            ->get();
        return $ret;
    }

    /**
     * @param $id
     * @return BackendTaskService
     * @throws \Exception
     */
    final public static function makeFromExisted($id)
    {
        $model = BackendTask::findOrFail($id);
        $types = self::types();
        if (isset($types[$model->type])) {
            $service = new $types[$model->type]['class']();
            $service->model = $model;
            return $service;
        }
        throw new \Exception('no such type. |id='.$model->id);
    }

    /**
     * @param array $originTargets
     * @param $user
     * @param array $originParams
     * @return static
     * @throws \Exception
     */
    public static function makeNew(array $originTargets, $user, array $originParams = []) {
        // 基础快速验证
        if (!static::$type) throw new \Exception('can run only in concrete class.');
        if ($user->getMorphClass() !== static::$userType) {
            throw new \Exception(__CLASS__.'this user type is not supported.');
        }
        $originTotal = count($originTargets);
        if ($originTotal > static::$maxTargetsNum) {
            //throw new \Exception('The number of targets exceed of the max limit num.'.$originTotal);
            throw new LogicException('当前可执行的标的数目为'.$originTotal.'，数目过大，请缩小筛选范围。');
        }

        //TODO 上锁

        $now = Carbon::now();
        $service = new static();

        //{{{ 判断当前该用户是否已经有在运行中的同类型任务，如果有，则可能拒绝
            //（ 如果是HOST，那么所有admin共用一个限制? [先这样限制] ）
        $predecessorQ = BackendTask::query();
        if (User::class === static::$userType) {
            $predecessorQ->where('user_id', $user->id);
        }
        $predecessorQ->where('user_type', static::$userType);
        $predecessorQ->where('type', static::$type)
            ->whereIn('status', [BackendTask::STATUS_INIT, BackendTask::STATUS_PROCESSING])
            ->where('created_at', '>', Carbon::parse($now)->subSeconds(3600*72));
        if ($predecessorQ->first()) {
            throw new LogicException('当前您已经有一个同类型的批量操作在进行中，请稍后再试。');
        }
        //}}}

        Helper::WriteLog(BackendTaskService::$logFile, 'Make New Start: '.static::$type.'|'.$user->id.'|'.json_encode($originParams));

        \DB::transaction(function () use($service, $originTargets, $user, $originParams, $now) {

            list($targets, $params, $progressTotal) = $service->validAndInitData($originTargets, $user, $originParams);
            foreach ($targets as &$_t) {
                $_t['status'] = BackendTask::TARGET_STATUS_INIT;
            }

            $model = new BackendTask();
            $model->type = static::$type;
            $model->user_type = $user->getMorphClass();
            $model->user_id = $user->id;
            $model->status = BackendTask::STATUS_INIT;
            $model->targets = $targets;
            $model->params = $params;
            $model->progress_current = 0;
            $model->progress_total = $progressTotal;
            $model->save();
            $service->model = $model;
            Helper::WriteLog(BackendTaskService::$logFile, 'Make New Succeed: '.static::$type.'|'.$user->id.'|'.$model->id);
        });

        return $service;
    }

    /**
     * @param array $originTargets
     * @param $user
     * @param array $originParams
     * @return array 必须返回 [array $targets, array $params, int $progressTotal]
     */
    abstract protected function validAndInitData(array $originTargets, $user, array $originParams) : array;

    protected function __construct()
    {
    }

    protected function __clone()
    {
    }

    public function dispatch()
    {
        foreach ($this->model->targets as $targetId => $_v) {
            BackendTaskProcessJob::dispatch($this->model->id, $targetId)->onQueue('backend_task');
        }
    }

    /**
     * @param $targetId
     * @throws \Exception
     */
    public function processJob($targetId)
    {
        if (BackendTask::STATUS_ENDED === $this->model->status) {
            return true;
        }
        $provedStatuses = [
            BackendTask::STATUS_INIT,
            BackendTask::STATUS_PROCESSING,
        ];
        if (!in_array($this->model->status, $provedStatuses)) {
            throw new \Exception('The backend task status failed to process job. | id='.$this->model->id);
        }
        $target = $this->model->targets[$targetId];
        if (BackendTask::TARGET_STATUS_ENDED == $target['status']) {
            return true;
        }

        //先把task的开始运行状态保存了
        $this->trySaveTaskStarted();

        \DB::transaction(function () use($targetId) {

            $progressPlus = $this->doJob($targetId, $target);
            Helper::WriteLog(BackendTaskService::$logFile, 'Process job Succeed: '.$this->model->id.'|'.$targetId);

            $target['status'] = BackendTask::TARGET_STATUS_ENDED;
            $this->updateTarget($targetId, $target);

            if (isset($this->model->failed_ids[$targetId])) {
                $tmpFailedIds = $this->model->failed_ids;
                unset($tmpFailedIds[$targetId]);
                $this->model->failed_ids = $tmpFailedIds;
            }

            $this->model->progress_current += $progressPlus;

            $this->processedAfter();
            $this->model->save();
        });

        return true;
    }

    protected function updateTarget($targetId, $target)
    {
        $tmpTargets = $this->model->targets;
        $tmpTargets[$targetId] = $target;
        $this->model->targets = $tmpTargets;
    }

    protected function trySaveTaskStarted()
    {
        $now = Carbon::now();
        if (BackendTask::STATUS_INIT === $this->model->status) {
            $this->model->status = BackendTask::STATUS_PROCESSING;
            $this->model->started_at = $now;
            $this->model->save();
        }
    }

    /**
     * @param $targetId
     * @param $target
     * @return int $progressPlus=进度加N
     */
    abstract protected function doJob($targetId, &$target) : int;

    protected function processedAfter()
    {
        $now = Carbon::now();
        if ($this->model->progress_current >= $this->model->progress_total) {
            $this->model->status = BackendTask::STATUS_ENDED;
            $this->model->ended_at = $now;
        }
    }

    public function dealFailedJobs($targetId, $errMsg)
    {
        $target = $this->model->targets[$targetId];
        if (BackendTask::TARGET_STATUS_ENDED == $target['status']) {
            return;
        }

        $this->trySaveTaskStarted();

        $target['status'] = BackendTask::TARGET_STATUS_FAILED;
        $target['error'] = str_limit($errMsg, 500);
        $this->updateTarget($targetId, $target);

        $failedIds = $this->model->failed_ids;
        $failedIds[$targetId] = 1;
        $this->model->failed_ids = $failedIds;

        $this->model->save();
    }

    public function isFinished()
    {
        $finished = false;
        if ($this->model->status === BackendTask::STATUS_ENDED) $finished = true;
        return $finished;
    }

    public function getTotalTargetNum()
    {
        return $this->model->progress_total;
    }
}
