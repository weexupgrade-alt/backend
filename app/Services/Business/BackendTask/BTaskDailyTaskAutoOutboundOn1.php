<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Helper;
use App\Models\DailyTask;
use App\Services\Internal\Notify\Feishu;
use App\Console\Commands\Sys\Charge\AutoOutboundWaitingForSortAndSortingOrders;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

class BTaskDailyTaskAutoOutboundOn1 extends BackendTaskService
{
    public const TYPE = 'daily_task_auto_outbound_on1';

    protected static $type = self::TYPE;

    protected static $targetType = DailyTask::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'dailyTaskAutoOutboundOn1';

    public static function validTargetsQuery(Builder $query)
    {
        return '';
    }

    protected function validAndInitData(array $originTargets, $user, array $originParams): array
    {
        return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    }

    protected function doJob($targetId, &$target): int
    {
        $dailyTask = DailyTask::find($targetId);
        try {
            if (!$dailyTask) {
                // @codingStandardsIgnoreLine
                throw new LogicException("任务不存在");
            }

            try {
                $execute = Artisan::call(AutoOutboundWaitingForSortAndSortingOrders::class, [
                    '--file' => Helper::ossUrl($dailyTask->file_url),
                    '--verify' => false
                ]);
                $dailyTask->execute_result = Artisan::output();
            } catch (\Throwable $e) {
                $execute = -1;
                $dailyTask->execute_result = $e->getMessage();
                Feishu::sendNotifyText(
                    "🚨 每日任务-自动出库 id={$targetId} 执行失败<br>异常信息：{$e->getMessage()}",
                    Feishu::LEVEL_ERROR
                );
            }

            if ($execute != 0) {
                $dailyTask->state = DailyTask::STATE_FAILED;
            } else {
                $dailyTask->state = DailyTask::STATE_COMPLETED;
            }
            $dailyTask->save();
            return 1;
        } catch (\Throwable $th) {
            Feishu::sendNotifyText(
                "🚨 每日任务-自动出库 id={$targetId} 执行失败<br>异常信息：{$th->getMessage()}",
                Feishu::LEVEL_ERROR
            );
            throw new LogicException($th->getMessage());
        }
    }
}
