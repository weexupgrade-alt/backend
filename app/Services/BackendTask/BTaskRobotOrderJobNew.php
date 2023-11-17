<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotOrderJob;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

class BTaskRobotOrderJobNew extends BackendTaskService
{
    public const TYPE = 'robot_order_job_new';

    protected static $type = self::TYPE;

    protected static $targetType = RobotOrderJob::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'newRobotOrderJob';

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
            $robotOrderJob = RobotOrderJob::query()->where('id', $targetId)->first();

            if (!$robotOrderJob) { /** @phpstan-ignore-line */
                throw new LogicException('未找到拣货作业：' . $targetId);
            }

            $robotOrderJob->new($this->model->params['isHold']);

            if (config('app.env') == 'testing') {
                return 1;
            }

            for ($i = 0; $i < 10; $i++) {
                \sleep(1);
                $robotOrderJob->refresh();
                switch ($robotOrderJob->state) {
                    case RobotOrderJob::STATE_ACCEPT:
                    case RobotOrderJob::STATE_HOLD:
                        // 接受，接受后更新为 HOLD
                        return 1;
                        break; /** @phpstan-ignore-line */
                    case RobotOrderJob::STATE_REJECT:
                        // 拒绝
                        throw new LogicException('作业被拒绝：' . $targetId);
                        break; /** @phpstan-ignore-line */

                    default:
                        // 继续
                        break;
                }
            }
            throw new LogicException("作业超时失败：" . $targetId);
        } catch (\Throwable $th) {
            throw new LogicException($th->getMessage());
        }
    }
}
