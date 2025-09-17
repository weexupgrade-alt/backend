<?php

namespace App;

use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskAdminBulkPutCommodityBatchCharge;
use App\Services\Business\BackendTask\BTaskAdminBulkTransportStorageHistoryCharge;
use App\Services\Business\BackendTask\BTaskAdminCommodityStorageCharge;
use App\Services\Business\BackendTask\BTaskAdminReturnBulkStorageHistoryCharge;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use App\Helper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BackendTask
 *
 * @property array $targets
 * @property int $status
 * @property int $progress_current
 * @property int $succeed_num
 * @property string|null $started_at
 * @property string|null $ended_at
 * @property string $download_url
 * @property string $error_log_download_url
 * @property string|null $error_log_json
 * @property int $id
 * @property string $type
 * @property string $user_type
 * @property int|null $user_id
 * @property int $progress_total
 * @property array|null $failed_ids
 * @property array|null $params
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $is_read
 * @property string $queue_name 队列名称
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $failed_num
 * @property-read mixed $name
 * @property-read mixed $status_name
 */
class BackendTask extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public const STATUS_INIT = 200;
    public const STATUS_PROCESSING = 300;
    public const STATUS_ENDED = 500;
    public const STATUS_FAILED = 100;

    public const TARGET_STATUS_FAILED = 100;
    public const TARGET_STATUS_INIT = 200;
    public const TARGET_STATUS_ENDED = 500;


    protected $table = 'backend_task';

    protected $casts = [
        'targets' => 'array',
        'params' => 'array',
        'failed_ids' => 'array',
        'started_at' => 'timestamp',
        'ended_at' => 'timestamp',
    ];

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // , 请求批次uuid,操作人名称，操作人角色名
        return [
            "",
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public static function activeStatusList()
    {
        return [
            BackendTask::STATUS_INIT,
            BackendTask::STATUS_PROCESSING
        ];
    }

    public static function activeNum($user, $showAllUsers = false)
    {
        $activeStatusList = BackendTask::activeStatusList();
        $query = BackendTask::query()->select(['progress_total', 'progress_current', 'succeed_num'])
                    ->whereIn('status', $activeStatusList);
        if ($showAllUsers) {
            $d = $query->get();
        } else {
            $unionQuery = clone $query;
            $d = $query->where('user_id', $user->id)
                ->where('user_type', $user->getMorphClass());
            if ($user->getMorphClass() == AdminUser::class) {
                $adminType = [
                    BTaskAdminBulkPutCommodityBatchCharge::TYPE,
                    BTaskAdminBulkTransportStorageHistoryCharge::TYPE,
                    BTaskAdminCommodityStorageCharge::TYPE,
                    BTaskAdminReturnBulkStorageHistoryCharge::TYPE,
                ];
                $unionQuery->where('created_at', '>', Carbon::today())
                    ->whereIn('type', $adminType);
                $d->union($unionQuery);
            }
            $d->get();
        }
        $activeNum = 0;
        $failedNum = 0;
        foreach ($d as $v) {
            $activeNum += max(0, $v['progress_total'] - $v['progress_current']);
            $failedNum += max(0, $v['progress_current'] - $v['succeed_num']);
        }
        return [$activeNum, $failedNum];
    }

    public static function showListsQuery($user)
    {
        $now = Carbon::now();
        $activeStatusList = BackendTask::activeStatusList();
        $selects = static::decoratedSelects();

        $query = BackendTask::query()->select($selects);
        if ($user->getMorphClass() == AdminUser::class) {
            // host用户可以在异步任务面板看到所有在执行的扣费计划任务
            $unionQuery = clone $query;
            $adminType = [
                BTaskAdminBulkPutCommodityBatchCharge::TYPE,
                BTaskAdminBulkTransportStorageHistoryCharge::TYPE,
                BTaskAdminCommodityStorageCharge::TYPE,
                BTaskAdminReturnBulkStorageHistoryCharge::TYPE,
            ];
            $unionQuery->where('created_at', '>', Carbon::today())
                ->whereIn('status', $activeStatusList)
                ->whereIn('type', $adminType);
            $query->union($unionQuery);
        }
        $backendTaskTypes = config('backend_task.typeGroupsWriter');
        $query->where('user_id', $user->id)
            ->where('user_type', $user->getMorphClass());
        $query->where(function ($_query) use ($activeStatusList, $now, $backendTaskTypes) {
            $_query->whereIn('status', $activeStatusList)
                ->orWhere('ended_at', '>', Carbon::parse($now)->subSeconds(3600)) // 已结束的保留显示1小时
                ->orWhere(function ($_query) use ($backendTaskTypes, $now) {
                    $_query->whereIn('type', $backendTaskTypes)
                        ->where('ended_at', '>', Carbon::parse($now)->subSeconds(86400)); // 导出任务 保留24小时
                });
        });

        $tasksQuery = $query->orderBy('status', 'asc')
            ->orderBy('created_at', 'desc');

        return $tasksQuery;
    }

    public static function showAllUsersListsQuery()
    {
        $now = Carbon::now();
        $activeStatusList = BackendTask::activeStatusList();
        $selects = static::decoratedSelects();
        $query = BackendTask::query()->select($selects);
        $backendTaskTypes = config('backend_task.typeGroupsWriter');
        $query->where(function ($_query) use ($activeStatusList, $now, $backendTaskTypes) {
            $_query->whereIn('status', $activeStatusList)
                ->orWhere(function ($_query) use ($now) {
                    $_query->where('ended_at', '>', Carbon::parse($now)->subSeconds(1800)); // 已结束的保留显示半小时
                })
                ->orWhere(function ($_query) use ($backendTaskTypes, $now) {
                    $_query->whereIn('type', $backendTaskTypes)
                        ->where('ended_at', '>', Carbon::parse($now)->subSeconds(86400)); // 导出任务 保留24小时
                });
        });
        $tasksQuery = $query->orderBy('status', 'asc')
            ->orderBy('created_at', 'desc');
        return $tasksQuery;
    }

    protected static function decoratedSelects()
    {
        $selects = ['id', 'type', 'status', 'user_type', 'user_id', 'progress_total', 'progress_current',
            'succeed_num', 'params', 'failed_ids', 'started_at', 'ended_at', 'created_at', 'is_read', 'download_url', 'error_log_download_url', 'error_log_json'];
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
        if (isset($this->params['taskName']) && !empty($this->params['taskName'])) {
            return $this->params['taskName'];
        }
        $typeConf = BackendTaskService::types($this->type);
        return $typeConf['name']();
    }

    public function getStatusNameAttribute()
    {
        $statuses = [
            self::STATUS_INIT => ['name' => Helper::trans('backend-task.get-status-name.waiting')],
            self::STATUS_PROCESSING => ['name' => Helper::trans('backend-task.get-status-name.processing')],
            self::STATUS_ENDED => ['name' => Helper::trans('backend-task.get-status-name.ended')],
            self::STATUS_FAILED => ['name' => Helper::trans('backend-task.get-status-name.failed')],
        ];
        return $statuses[$this->status]['name'];
    }

    public function getFailedNumAttribute()
    {
        return count($this->failed_ids);
    }

    /**
     * @desc 获取下载地址时候自动转换为oss绝对路径
     * @param $downloadUrl
     * @return string|null
     */
    public function getDownloadUrlAttribute($downloadUrl): ?string
    {
        return Helper::ossUrl($downloadUrl);
    }

    /**
     * @desc 保存下载地址时候自动转换为oss相对路径
     * @param $downloadUrl
     * @return void
     */
    public function setDownloadUrlAttribute($downloadUrl): void
    {
        if ($downloadUrl === null) {
            $this->attributes['download_url'] = null;
            return;
        }
        $downloadUrl = urldecode($downloadUrl);
        $path = parse_url($downloadUrl, PHP_URL_PATH);
        $this->attributes['download_url'] = Helper::ossPath($path);
    }

    /**
     * @desc 获取错误日志下载地址时候自动转换为oss绝对路径
     * @param $errorLogDownloadUrl
     * @return string|null
     */
    public function getErrorLogDownloadUrlAttribute($errorLogDownloadUrl): ?string
    {
        return Helper::ossUrl($errorLogDownloadUrl);
    }

    /**
     * @desc 保存错误日志下载地址时候自动转换为oss相对路径
     * @param $errorLogDownloadUrl
     * @return void
     */
    public function setErrorLogDownloadUrlAttribute($errorLogDownloadUrl): void
    {
        if ($errorLogDownloadUrl === null) {
            $this->attributes['error_log_download_url'] = null;
            return;
        }
        $errorLogDownloadUrl = urldecode($errorLogDownloadUrl);
        $path = parse_url($errorLogDownloadUrl, PHP_URL_PATH);
        $this->attributes['error_log_download_url'] = Helper::ossPath($path);
    }

    /**
     * User: Yan
     * DateTime: 2024/7/31
     * @param $user
     * @return array 查询是否有已完成未读的
     * 查询是否有已完成未读的
     */
    public static function selectExcelIsRead($user): array
    {
        $backendTaskTypes = config('backend_task.typeGroupsWriter');
        $now = Carbon::now();
        $query = BackendTask::query();
        $query->where('user_id', $user->id)
            ->whereIn('type', $backendTaskTypes)
            ->where('status', BackendTask::STATUS_ENDED)
            ->where('is_read', 0)
            ->where('user_type', $user->getMorphClass())
            ->where('ended_at', '>', Carbon::parse($now)->subSeconds(86400)); // 导出任务 保留24小时
        $task_name_arr = $query->pluck('type')->map(function ($item) {
            return BackendTaskService::types($item)['name'];
        })->toArray();
        $count = (int)$query->count();
        if ($count > 0) {
            self::putExcelIsRead($user);
        }
        return [
            'count'       => $count, // 将计数强制转换为整数
            'taskNameArr' => $task_name_arr
        ];
    }

    public static function putExcelIsRead($user): int
    {
        $backendTaskTypes = config('backend_task.typeGroupsWriter');
        $now = Carbon::now();
        $query = BackendTask::query();
        $query->where('user_id', $user->id)
            ->whereIn('type', $backendTaskTypes)
            ->where('status', BackendTask::STATUS_ENDED)
            ->where('is_read', 0)
            ->where('user_type', $user->getMorphClass())
            ->where('ended_at', '>', Carbon::parse($now)->subSeconds(86400)); // 导出任务 保留24小时
        return $query->update(['is_read' => 1]);
    }

    public function getErrorLogJsonAttribute($value)
    {
        if (!empty($value)) {
            $encodedValue = mb_convert_encoding($value, 'UTF-8', 'auto');
            return json_decode($encodedValue, true) ?? null;
        }
        return null;
    }
}
