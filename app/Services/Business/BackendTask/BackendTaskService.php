<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\BackendTask;
use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\BackendTaskProcessJob;
use App\OutboundOrder;
use App\Services\Global\SysLock\LockDefine;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/**
 * @property string $name
 */
abstract class BackendTaskService
{
    public static $logFile = 'backend_task';
    public static function getName(): string
    {
        return static::getName();
    }
    public static string $redisRunNngKey = Helper::REDIS_KEY_PREFIX . 'BackendTask:running';

    public static $maxTargetsNum = 1000;

    public static $maxRunTime = 3600 * 3; // 超时时长 // 涉及 redis 缓存时间+900
    public static $timeOutMaxRunTime = 60 * 20; // 超时时长 20分钟
    public static $warningTime = 60 * 20; // 20分钟 预警时间
    public static $warningWhitelistTime = 60 * 10; // 10分钟 白名单预警时间

    protected static $types = [];

    protected static $type;

    protected static $targetType;

    protected static $detailsSelects = [];

    protected static $userType = User::class;

    protected static $action = '';

    /**
     * @var BackendTask
     */
    protected $model;

    final public static function types($specificType = null)
    {
        if (empty(static::$types)) {
            static::$types = config('backend_task.types');
        }

        if ($specificType) {
            return static::$types[$specificType];
        }
        return static::$types;
    }

    public static function exclusiveTypes($type)
    {
        $config = config('backend_task.exclusiveTypeGroups');
        foreach ($config as $group) {
            if (in_array($type, $group)) {
                return $group;
            }
        }
        return null;
    }


    public static function getJobMark($targetType, $asynMarkChildId)
    {
        $ret = Cache::get(static::jobMarkKey($targetType, $asynMarkChildId), null);
        if ($ret && !empty($ret)) {
            !is_array($ret) && $ret = json_decode($ret, true);
            return $ret;
        }
        return null;
    }

    protected static function jobMarkKey($targetType, $asynMarkChildId)
    {
        //要保证不同的task，只要类型和标的一样，那么生成的key是一样的。
        return 'BACKEND_TASK|JOB_MARK|' . $targetType . '|' . $asynMarkChildId;
    }

    abstract public static function validTargetsQuery(Builder $query);

    /**
     * 通过任务ID实例化任务服务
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
        throw new \Exception('no such type. |id=' . $model->id);
    }

    // 仅创建btask用于进度更新，不生产子任务
    public static function makeNewForProgress($progressTotal, $user)
    {
        Helper::WriteLog(BackendTaskService::$logFile, 'Make New For Count Start: ' . static::$type . '|' . $user->id);
        $model = new BackendTask();
        $model->type = static::$type;
        $model->user_type = $user->getMorphClass();
        $model->user_id = $user->id;
        $model->status = BackendTask::STATUS_INIT;
        $model->targets = [];
        $model->params = [];
        $model->progress_total = $progressTotal;
        $model->progress_current = 0;
        $model->succeed_num = 0;
        $model->failed_ids = [];
        $model->save();
        Helper::WriteLog(BackendTaskService::$logFile, 'Make New For Count Succeed: ' . static::$type . '|' . $user->id);
    }

    /**
     * @param array $originTargets
     * @param $user
     * @return void
     * @throws \Exception
     */
    protected static function checkMakeNewVaild(array $originTargets, $user)
    {
        // 基础快速验证
        if (!static::$type) {
            throw new LogicException(Helper::trans('backend-task.check-make-new-valid.concrete-class'));
        }
        if ($user->getMorphClass() !== static::$userType) {
            throw new LogicException(Helper::trans('backend-task.check-make-new-valid.user-type-not-supported', ['class' => __CLASS__]));
        }
        $originTotal = count($originTargets);
        if ($originTotal > static::$maxTargetsNum) {
            throw new LogicException(Helper::trans('backend-task.check-make-new-valid.targets-too-many', ['count' => $originTotal]));
        }
        if ($originTotal <= 0) {
            throw new LogicException(Helper::trans('backend-task.check-make-new-valid.no-targets'));
        }
    }

    /**
     * @param $user
     * @param array $originParams
     * @param string $now
     * @return void
     * @throws \Exception
     */
    protected static function checkMakeNewLimit($user, array $originParams, $now)
    {
        //判断当前该用户是否已经有在运行中的同类型任务，如果有，则可能拒绝
        //如果是HOST，那么所有admin共用一个限制? [先这样限制]
        $predecessorQ = BackendTask::query();
        if (User::class === static::$userType) {
            $predecessorQ->where('user_id', $user->id);
        }
        $predecessorQ->where('user_type', static::$userType);
        //如果是有同组的操作存在，也一样禁止。例如：用户一般是选择“草稿”状态的订单来确认或废弃的，那么这两种跨页操作就不应该允许同时创建。
        $exclusiveTypes = static::exclusiveTypes(static::$type);
        if (!empty($exclusiveTypes)) {
            $predecessorQ->whereIn('type', $exclusiveTypes);
        } else {
            $predecessorQ->where('type', static::$type);
        }
        $predecessorQ->whereIn('status', [BackendTask::STATUS_INIT, BackendTask::STATUS_PROCESSING])
            ->where('created_at', '>', Carbon::parse($now)->subSeconds(3600 * 3));

        if (!isset($originParams['concurrency'])) {
            if ($predecessorQ->first()) {
                if (AdminUser::class === static::$userType) {
                    throw new LogicException(Helper::trans('backend-task.check-make-new-limit.admin-concurrency'));
                } else {
                    throw new LogicException(Helper::trans('backend-task.check-make-new-limit.user-concurrency'));
                }
            }
        } else {
            if ($predecessorQ->count() >= $originParams['concurrency']) {
                throw new LogicException(Helper::trans('backend-task.check-make-new-limit.max-concurrency', ['count' => $predecessorQ->count()]));
            }
        }
    }

    /**
     * @param array $originTargets
     * @param $user
     * @param array $originParams
     * @return static
     * @throws \Exception
     */
    public static function makeNew(array $originTargets, $user, array $originParams = [], string $startDate = '')
    {
        $isSubsequenceTask = false;
        if (isset($originParams['isSubsequenceTask']) && true === $originParams['isSubsequenceTask']) {
            $isSubsequenceTask = true; // 指定这是分割出来的跟随任务，只要第一任务成功，那么后续应该不受一些限制
            Cache::lock(LockDefine::backendTaskUser($user))->forceRelease(); //把前一个锁解掉，真正的锁在后面
            Helper::WriteLog(BackendTaskService::$logFile, 'isSubsequenceTask=true. count=' . count($originTargets));
        }

        static::checkMakeNewVaild($originTargets, $user);

        $service = new static();

//        $lock = Cache::lock(LockDefine::backendTaskUser($user), 50);
//        if (!$lock->get()) {
//            throw new LogicException('当前有相同类型的任务正在创建中，请重试。');
//        }

        $now = Carbon::now();

        if (!$isSubsequenceTask) {
            static::checkMakeNewLimit($user, $originParams, $now);
        }

        Helper::WriteLog(BackendTaskService::$logFile, 'Make New Start: ' . static::$type . '|' . $user->id . '|' . json_encode($originParams));
        $backendTaskTypes = config('backend_task.typeGroupsWriter');

        \DB::transaction(function () use ($service, $originTargets, $user, $originParams, $now, $backendTaskTypes, $startDate) {

            list($targets, $params, $progressTotal) = $service->validAndInitData($originTargets, $user, $originParams);
            foreach ($targets as &$_t) {
                $_t['status'] = BackendTask::TARGET_STATUS_INIT;
            }

            $model = new BackendTask();
            $model->type = static::$type;
            if (in_array(static::$type, $backendTaskTypes)) {// 针对于异步导出 先查询再异步处理数据 所以需要把查询时间也算进开始时间
                $model->started_at = $startDate;
            }
            $model->user_type = $user->getMorphClass();
            $model->user_id = $user->id;
            $model->status = BackendTask::STATUS_INIT;
            $model->targets = $targets;
            $model->params = $params;
            $model->progress_total = $progressTotal;
            $model->progress_current = 0;
            $model->succeed_num = 0;
            $model->failed_ids = [];
            $model->save();
            $service->model = $model;
            Helper::WriteLog(BackendTaskService::$logFile, 'Make New Succeed: ' . static::$type . '|' . $user->id . '|' . $model->id);
        });
//        $lock->release();
        return $service;
    }

    protected function __construct()
    {
        if (empty(static::$type) || empty(static::$targetType)) {
            throw new \Exception('construct lacks properties.');
        }
    }

    protected function __clone()
    {
    }

    public function dispatch($specificQueue = null, bool $afterCommit = false)
    {
        // 批量确认任务，根据规则选择不同队列 https://github.com/zipto/backend-app/issues/4166#issuecomment-2858892397
        $queue = $this->queueSelectionByRules(
            static::$type,
            $this->model->user_id
        );
        Helper::writeLog(
            static::$logFile,
            'Queue Selection'
            . ', type => ' . static::$type
                . ', userId => ' . $this->model->user_id
                . ', targetsCount => ' . count($this->model->targets)
                . ', queue => ' . $queue
        );
        if (!$queue) {
            if (!is_null($specificQueue)) {
                $queue = $specificQueue;
            } else {
                //交替使用两个队列，防止堵死
                $queue = 'backend_task';
                $queueCacheKey = 'BACKEND_TASK|QUEUE_SEQ';
                $queueSeq = Cache::get($queueCacheKey, 0);
                if ($queueSeq > 0 && ($queueSeq % 2 === 1)) {
                    $queue = 'backend_task_second';
                }
            }
        }
        // 保存 BackendTask 任务的队列名称
        \DB::transaction(function () use ($queue) {
            $this->model->queue_name = $queue;
            $this->model->save();
        });
        Helper::writeLog(static::$logFile, 'Using queue:' . $queue);

        foreach ($this->model->targets as $targetId => $_v) {
            if ($afterCommit) {
                BackendTaskProcessJob::dispatch($this->model->id, $targetId)
                    ->onQueue($queue)
                    ->afterCommit();
            } else {
                BackendTaskProcessJob::dispatch($this->model->id, $targetId)
                ->onQueue($queue);
            }

            //给标的记录一个执行中的标记
            $jobMarkKey = static::jobMarkKey(static::$targetType, $targetId);
            $jobMarkData = [
                'type' => static::$type,
                'action' => static::$action,
                'targetId' => $targetId,
                'lastTaskId' => $this->model->taskId,
            ];
            Cache::put($jobMarkKey, $jobMarkData, static::$maxRunTime + 900);
        }
        isset($queueCacheKey) && Cache::increment($queueCacheKey);
    }

    /**
     * ---根据规则选择不同队列 https://github.com/zipto/backend-app/issues/3412 -- 已废弃2025-05-10
     * 根据新规则
     * 1. 新增队列池（新增） backend_task_1 ~ _5
     * 2. 用户专属队列（原有）    backend_task_user_{userId}
     * 3. 后台队列池（原有） backend_task、backend_task_second、backend_task_osm、backend_task_massive_confirm
     * 用户专属队列优先级最高，其次在新增队列池（新增）+ 后台队列池（原有）分配队列排队数量低的
     * https://github.com/zipto/backend-app/issues/4166#issuecomment-2858892397
     *
     * https://github.com/zipto/backend-app/issues/4477 // 大客户专属队列队列调度优化（动态分发策略）
     * @param string $type 任务类型
     * @param $userId
     * // param int $targetsCount 标的数量 废弃
     */
    public static function queueSelectionByRules(string $type, $userId)
    {
        $queueSelectionConfig = config('backend_task.queueSelection');
        if (in_array($type, $queueSelectionConfig['taskTypes'])) {
            // 判断是否是VIP 大客户
            $rules = $queueSelectionConfig['rules'];
            $rulesByUserId = $rules['byUserId'];
            if (isset($rulesByUserId[$userId])) {
                $queueLoad = [];
                $vipQueueNames = $rules['vipQueuePool'];
                $userQueueName = $rulesByUserId[$userId]['queueName'];
                // 1. 先检查$userQueueNames是否被占用
                if (Redis::llen('queues:' . $userQueueName) > 0) {
                    // 2. 如果被占用 则从$vipQueueNames中选择一个队列 队列数大小排序
                    foreach ($vipQueueNames as $queueName) {
                        $queueLoad[$queueName] = Redis::llen('queues:' . $queueName); // 获取每个队列当前排队任务数
                    }
                    // 按照任务数升序排序
                    asort($queueLoad);
                    return array_key_first($queueLoad) ?? $userQueueName; // 获取第一个队列名
                } else {
                    // 3. 如果没有被占用 则使用$userQueueName
                    return $userQueueName;
                }
            } else {
                // 如果不是VIP用户，则使用公共优先级队列池分配队列
                $queueNames = $rules['queuePool']; // 所有待选择的队列名
                $queueLoad = [];
                foreach ($queueNames as $queueName) {
                    $queueLoad[$queueName] = Redis::llen('queues:' . $queueName); // 获取每个队列当前排队任务数
                }
                // 按照任务数升序排序
                asort($queueLoad);
                return array_key_first($queueLoad) ?? 'backend_task'; // 获取第一个队列名
            }
        }
        return null;
    }

    /**
     * @param array $originTargets
     * @param $user
     * @param array $originParams
     * @return array 必须返回 [array $targets, array $params, int $progressTotal]
     */
    abstract protected function validAndInitData(array $originTargets, $user, array $originParams): array;

    // phpcs:ignore
    protected function _defaultValidAndInitData(array $originTargets, $user, array $originParams)
    {
        $targets = [];
        foreach ($originTargets as $targetId) {
            $targets[$targetId] = [
            ];
        }
        $originAudit = [
            'request_audit' => \Helper::getCurrentRequestUUidAndUserAndRoleName(),
        ];
        $originParams = array_merge($originParams, $originAudit);
        return [$targets, $originParams, count($targets)];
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
            throw new \Exception('The backend task status failed to process job. | id=' . $this->model->id);
        }
        $target = $this->model->targets[$targetId];
        //BackendTask 的子任务执行之后，不允许再次重试
        //https://github.com/zipto/backend-app/issues/2985
        if (BackendTask::TARGET_STATUS_INIT != $target['status']) {
            return true;
        }

        //先把task的开始运行状态保存了
        $this->trySaveTaskStarted();

        \DB::transaction(function () use ($targetId) {

            $succeedPlusNum = $this->doJob($targetId, $target);
            Helper::WriteLog(BackendTaskService::$logFile, 'Process job Succeed: ' . $this->model->id . '|' . $targetId);

            $target['status'] = BackendTask::TARGET_STATUS_ENDED;
            $this->updateTarget($targetId, $target);

            if (isset($this->model->failed_ids[$targetId])) {
                $tmpFailedIds = $this->model->failed_ids;
                unset($tmpFailedIds[$targetId]);
                $this->model->failed_ids = $tmpFailedIds;
            }

            $this->model->succeed_num += $succeedPlusNum;

            $this->forwardProgress($targetId);

            if (Cache::has(LockDefine::backendTaskEnded($this->model->id))) {
                Helper::WriteLog(BackendTaskService::$logFile, 'Process job TaskNotUpdated by lock: ' . $this->model->id . '|' . $targetId . '|' . json_encode($target));
            } else {
                $this->model->save();
            }
        });

        return true;
    }

    protected function updateTarget($targetId, $target)
    {
        $tmpTargets = $this->model->targets;
        $tmpTargets[$targetId] = $target;
        $this->model->targets = $tmpTargets;
    }

    public function trySaveTaskStarted()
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
     * @return int $succeedNum=成功数加N
     * @throws \Exception
     */
    abstract protected function doJob($targetId, &$target): int;

    protected function forwardProgress($targetId)
    {
        $now = Carbon::now();
        $this->model->progress_current = $this->model->succeed_num + $this->model->failed_num;
        if ($this->model->progress_current >= $this->model->progress_total) {
            $this->model->status = BackendTask::STATUS_ENDED;
            $this->model->ended_at = $now;
        }

        //把执行中的标记给去除
        $markKey = static::jobMarkKey(static::$targetType, $targetId);
        Cache::forget($markKey);


        $queueSelectionConfig = config('backend_task.queueSelection');
        // 如果当前任务是「批量确认任务」且完成任务 删除锁
        if (in_array($this->model->type, $queueSelectionConfig['taskTypes'])) {
            $typeLock = SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $targetId;
            SimpleRoughLock::delete($typeLock);
        }
    }

    public function dealFailedJobs($targetId, \Throwable $exception)
    {
        if (Cache::has(LockDefine::backendTaskEnded($this->model->id))) {
            Helper::WriteLog(BackendTaskService::$logFile, 'Process job NotFailed by lock: ' . $this->model->id . '|' . $targetId . '|' . $exception->getMessage());
            return;
        }

        $target = $this->model->targets[$targetId];
        if (BackendTask::TARGET_STATUS_ENDED == $target['status']) {
            return;
        }

        $this->trySaveTaskStarted();

        $target['status'] = BackendTask::TARGET_STATUS_FAILED;
        try {
            $target['error'] = str_limit($exception->getMessage(), 500);
            $target['errLine'] = $exception->getLine();
        } catch (\Exception  $te) {
        }
        $this->updateTarget($targetId, $target);

        $failedIds = $this->model->failed_ids;
        $failedIds[$targetId] = 1;
        $this->model->failed_ids = $failedIds;

        //失败也照样算进度。
        $this->forwardProgress($targetId);
        $queueSelectionConfig = config('backend_task.queueSelection');
        // 如果当前任务是「批量确认任务」失败需要删除锁, 如果状态还是在「确认中」状态则需要回滚到草稿
        if (in_array($this->model->type, $queueSelectionConfig['taskTypes'])) {
            $order = OutboundOrder::find($targetId);
            if ($order->isBulkOrder()) {
                $bulkOrder = BulkOutboundOrder::find($targetId);
                if ($order->state == OutboundOrder::STATE_CONFIRMING) {
                    $bulkOrder->runEvent('cancel_confirm');
                }
            } else {
                if ($order->state == OutboundOrder::STATE_CONFIRMING) {
                    $order->runEvent('cancel_confirm');
                }
            }
            $order->deleteBanLock();
        }
        $this->model->save();
    }

    /**
     * 异步处理任务失败情况，用于大宗批量确认打水印失败的情况
     */
    public function asyncDealFailedJobs($targetId, \Throwable $exception)
    {
        $target = $this->model->targets[$targetId];
        $target['status'] = BackendTask::TARGET_STATUS_FAILED;
        try {
            $target['error'] = str_limit($exception->getMessage(), 500);
            $target['errLine'] = $exception->getLine();
        } catch (\Exception  $te) {
        }
        $this->updateTarget($targetId, $target);

        $failedIds = $this->model->failed_ids;
        $failedIds[$targetId] = 1;
        $this->model->failed_ids = $failedIds;
        $this->forwardProgress($targetId);

        $this->model->save();
    }

    /**
     * 异步处理任务成功情况，用于大宗批量确认打水印成功的情况
     */
    public function asyncDealSuccessJobs($targetId)
    {
        $target = $this->model->targets[$targetId];
        $target['status'] = BackendTask::TARGET_STATUS_ENDED;
        $this->updateTarget($targetId, $target);
        $this->model->succeed_num++;
        $this->forwardProgress($targetId);
        $this->model->save();
    }

    public function endAllByTimeout()
    {
        /** @var string $now */
        $now = Carbon::now();
        $newTargets = $this->model->targets;
        $newFailedIds = $this->model->failed_ids;
        foreach ($newTargets as $_targetId => &$_target) {
            if (
                $_target['status'] === BackendTask::TARGET_STATUS_FAILED
                || $_target['status'] === BackendTask::TARGET_STATUS_ENDED
            ) {
                continue;
            }
            $_target['status'] = BackendTask::TARGET_STATUS_FAILED;
            $_target['error'] = Helper::trans('async-task.timeout');
            $_target['errLine'] = 0;
            $newFailedIds[$_targetId] = 1;
            //把执行中的标记给去除
            $markKey = static::jobMarkKey(static::$targetType, $_targetId);
            Cache::forget($markKey);
        }

        $this->model->targets = $newTargets;
        $this->model->failed_ids = $newFailedIds;
        $this->model->progress_current = $this->model->progress_total;
        $this->model->status = BackendTask::STATUS_ENDED;
        $this->model->ended_at = $now;
        $this->model->error_log_json = json_encode([
            'messages' => [(string)Helper::trans('async-task.timeout-message')],
        ], JSON_UNESCAPED_UNICODE);
        if (is_null($this->model->started_at)) {
            $this->model->started_at = $now;
        }
        $this->model->save();

        Helper::writeLog(BackendTaskService::$logFile, 'endAllByTimeout succeed:' . $this->model->id);
    }

    /**
     * 是否结束或超时
     * @return bool
     */
    public function canEndByTimeout($maxRunTime = null)
    {
        if ($this->model->status === BackendTask::STATUS_ENDED) {
            return false;
        }
        $timeoutPoint = Carbon::now()->subSeconds($maxRunTime ?? static::$maxRunTime);
        if ($this->model->created_at > $timeoutPoint) {
            return false;
        }

        return true;
    }

    public function getTotalTargetNum()
    {
        return $this->model->progress_total;
    }

    public function getDetails($isDecorateTask = true)
    {
        if ($isDecorateTask) {
            BackendTask::decorateTask($this->model);
        }
        $details = $this->model->toArray();
        $details['failedDetails'] = [];
        foreach ($this->model->targets as $tId => $t) {
            if ($t['status'] !== BackendTask::TARGET_STATUS_FAILED) {
                continue;
            }
            $item = $t;
            $query = static::$targetType::withTrashed();
            $_targetModel = $query->select(static::$detailsSelects)->where('id', (int)$tId)->first();
            $item['target_name'] = $_targetModel->target_name;
            $details['failedDetails'][] = $item;
        }
        return $details;
    }

    public function getModelId()
    {
        return $this->model->id;
    }

    public static function getExcelName(string $userId = null, string $warehouseCode = null): string
    {
        $postfix = '.csv';
        $date = time();
        return ($userId ? $userId . '-' : null) .
            ($warehouseCode ? $warehouseCode . '-' : null) .
            $date . '—' . self::getName() . $postfix;
    }

    /**
     * Redis 集合 key：记录所有正在运行的后台任务 ID
     */
    public static function markRunning($taskId): void
    {
        Redis::sadd(static::$redisRunNngKey, $taskId);
    }

    /**
     * 取消标记正在运行的后台任务
     *
     * @param  $taskId // 任务 ID
     */
    public static function unmarkRunning($taskId): void
    {
        Redis::srem(static::$redisRunNngKey, $taskId);
    }

    /**
     * 获取所有正在运行的后台任务 ID
     *
     * @return array
     */
    public static function getRunningTasks(): array
    {
        return Redis::smembers(static::$redisRunNngKey);
    }
}
