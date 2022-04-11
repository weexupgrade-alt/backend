<?php

namespace App\Services\BackendTask;

use App\BackendTask;
use App\Jobs\BackendTaskProcessJob;

abstract class BackendTaskService
{
    protected static $types = [];

    public static $logFile = 'backend_task';

    protected static $type;

    protected static $maxTargetsNum = 10000;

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
        if (!static::$type) throw new \Exception('can run only in concrete class.');

        $originTotal = count($originTargets);
        if ($originTotal > static::$maxTargetsNum) {
            throw new \Exception('The number of targets exceed of the max limit num.'.$originTotal);
        }

        $service = new static();
        \DB::transaction(function () use($service, $originTargets, $user, $originParams) {
            list($targets, $params, $progressTotal) = $service->initTargets($originTargets, $user, $originParams);
            foreach ($targets as $_t) {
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
        });

        return $service;
    }

    /**
     * @param array $originTargets
     * @param $user
     * @param array $originParams
     * @return array 必须返回 [array $targets, array $params, int $progressTotal]
     */
    abstract protected function initTargets(array $originTargets, $user, array $originParams) : array;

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

    public function isFinished()
    {
        $finished = false;
        if ($this->model->status === BackendTask::STATUS_ENDED) $finished = true;
        return $finished;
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
            //throw new \Exception('The target status failed to process job. | id='.$this->model->id.' | targetId='.$targetId);
        }

        \DB::transaction(function () use($targetId) {
            list($result, $progressPlus) = $this->doJob($targetId, $target);
            if (true === $result) {
                $target['status'] = BackendTask::TARGET_STATUS_ENDED;
                $this->model->targets[$targetId] = $target;
                if (isset($this->model->failed_ids[$targetId])) {
                    unset($this->model->failed_ids[$targetId]);
                }
                $this->model->progress_current += $progressPlus;
                $this->processedAfter();
                $this->model->save();
            }
        });

        return true;
    }

    abstract protected function doJob($targetId, &$target);

    protected function processedAfter()
    {
        if ($this->model->progress_current >= $this->model->progress_total) {
            $this->model->status = BackendTask::STATUS_ENDED;
        }
    }

    public function dealFailedJobs($targetId, $errMsg)
    {
        $target = $this->model->targets[$targetId];
        if (BackendTask::TARGET_STATUS_ENDED == $target['status']) {
            return;
        }
        $target['status'] = BackendTask::TARGET_STATUS_FAILED;
        $target['error'] = str_limit($errMsg, 500);
        $this->model->targets[$targetId] = $target;
        $this->model->failed_ids[$targetId] = 1;
        $this->model->save();
    }
}
