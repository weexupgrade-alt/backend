<?php

namespace App\Services\Business\AsyncTask;

use App\BackendTask;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Global\SysLock\LockDefine;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class AsyncTaskService
{
    protected string $queue_waiting = '{redis-queue}-waiting';

    protected mixed $redis;

    public function __construct()
    {
        $this->redis = Redis::connection()->client();
    }

    /**
     * User: Yan
     * DateTime: 2024/7/30
     * @param string $queue 队列名称
     * @param int $delay 延迟参数
     * @return bool|int 异步服务Redis队列抛入
     * 异步服务Redis队列抛入
     */
    public function redisLPush(string $queue, $data, int $delay = 0): bool|int
    {
        try {
            $now = time();
            $data['language'] = App::getLocale();
            $package_str = json_encode([
                'id'       => rand(),
                'time'     => $now,
                'delay'    => $delay,
                'attempts' => 0,
                'queue'    => $queue,
                'data'     => $data
            ]);
            return $this->redis->lPush($this->queue_waiting . $queue, $package_str);
        } catch (\Throwable $throwable) {
            $message = $throwable->getMessage();
            $traceText = $throwable->getTraceAsString();
            // @codingStandardsIgnoreStart
            Feishu::sendNotifyText(
                '异步服务推送队列异常：' . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_WARN,
            );
            // @codingStandardsIgnoreEnd
            Helper::writeLog('async_excel_writer_log', $message);
            return 0;
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/7/30
     * @param array $params
     * @return bool 异步回调服务
     * 异步回调服务
     * @throws LogicException
     */
    public function asyncExcelWriterCallback(array $params): bool
    {
        $lock = Cache::lock(LockDefine::invOrderChecking($params['id']), 50);
        if (!$lock->get()) {
            throw new LogicException(Helper::trans('async-task.async-excel-writer-callback.task-exists'));
        }
        $model = new BackendTask();

        /** @var BackendTask|null $first */
        $first = $model->query()->where('id', $params['id'])->first();
        if (is_null($first)) {
            throw new LogicException(Helper::trans('async-task.async-excel-writer-callback.task-not-found'));
        }
        DB::transaction(function () use ($first, $params) {
            $targets = $first->targets;
            foreach ($targets as &$v) {
                $v['status'] = $params['status'];
            }
            $first->targets = $targets;
            $first->status = $params['status'];
            if (empty($params['type'])) {
                $first->progress_current = $params['status'] == BackendTask::STATUS_ENDED ? 1 : 0;
                $first->succeed_num = $params['status'] == BackendTask::STATUS_ENDED ? 1 : 0;
            }
            if ($params['status'] == BackendTask::STATUS_ENDED) {
                $first->ended_at = Carbon::now();
                $first->download_url = !empty($params['download_url']) ? $params['download_url'] : '';
                if (!empty($params['error_log_download_url'])) {
                    $first->error_log_download_url = $params['error_log_download_url'];
                }
                // json格式错误日志
                if (!empty($params['error_log_json'])) {
                    $first->error_log_json = $params['error_log_json'];
                }
            }
            $first->save();
        });
        $lock->release();
        return true;
    }

    /**
     * User: Yan
     * DateTime: 2024/8/30
     * 导入回调插入接口
     */
    public function asyncExcelReaderTask(array $params)
    {
        // 根据backend-task任务id查询对应的reader
        $readerType = BackendTask::query()->where('id', $params['id'])->value('type');
        $backendTaskTypes = config('backend_task.types');
        $reflectionClass = new $backendTaskTypes[$readerType]['reader'](
            $params['user_id'],
            $backendTaskTypes[$readerType]['reader']
        );
        return $reflectionClass->setRow($params['data'], $params['user_id'], $params['id']);
    }

    public function asyncWriterCheckData(array $params)
    {
        $backendTaskTypes = config('backend_task.types');
        $reflectionClass = new $backendTaskTypes[$params['type']]['reader'](
            $params['user_id'],
            $backendTaskTypes[$params['type']]['reader']
        );
        return $reflectionClass->checkData($params['user_id'], $params['data']);
    }
}
