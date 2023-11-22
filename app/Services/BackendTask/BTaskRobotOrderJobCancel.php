<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotOrderJob;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

class BTaskRobotOrderJobCancel extends BackendTaskService
{
    public const TYPE = 'robot_order_job_cancel';

    protected static $type = self::TYPE;

    protected static $targetType = RobotOrderJob::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'cancelRobotOrderJob';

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
        try {
            /** @var RobotOrderJob $robotOrderJob */
            $robotOrderJob = RobotOrderJob::query()
                ->withTrashed()
                ->where('id', $targetId)
                ->first();

            if (!$robotOrderJob) { /** @phpstan-ignore-line */
                throw new LogicException('未找到拣货作业：' . $targetId);
            }

            $robotOrderJob->cancel();

            if (config('app.env') == 'testing') {
                return 1;
            }

            for ($i = 0; $i < 10; $i++) {
                \sleep(1);
                $robotOrderJob->refresh();
                switch ($robotOrderJob->state) {
                    case RobotOrderJob::STATE_CANCELED:
                        // 取消成功 CANCELED
                        return 1;
                        break; /** @phpstan-ignore-line */
                    case RobotOrderJob::STATE_ACCEPT:
                    case RobotOrderJob::STATE_PROCESSING:
                    case RobotOrderJob::STATE_HOLD:
                        // 暂停失败
                        throw new LogicException('作业取消被拒绝：' . $targetId);
                        break; /** @phpstan-ignore-line */

                    default:
                        // 继续
                        break;
                }
            }
            throw new LogicException("作业取消超时失败：" . $targetId);
        } catch (\Throwable $th) {
            throw new LogicException($th->getMessage());
        }
    }
}
