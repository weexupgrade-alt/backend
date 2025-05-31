<?php

namespace App\Services\Business\BackendTask;

use App\CommodityDiscard;
use App\Helper;
use App\Exceptions\LogicException;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class BTaskCommodityDiscardCancel extends BackendTaskService
{
    public const TYPE = 'commodity_discard_cancel';

    protected static $type = self::TYPE;

    protected static $targetType = CommodityDiscard::class;

    protected static $userType = User::class;

    protected function validAndInitData(array $originTargets, $user, array $originParams): array
    {
        return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    }

    public static function validTargetsQuery(Builder $query)
    {
        return '';
    }

    protected function doJob($targetId, &$target): int
    {
        /** @var CommodityDiscard $commodityDiscard */
        $commodityDiscard = CommodityDiscard::query()->find($targetId);
        if (!$commodityDiscard) { /** @phpstan-ignore-line */
            throw new LogicException(Helper::trans('b-task-commodity-discard-cancel.do-job.not-found', ['id' => $targetId]));
        }
        if ($commodityDiscard->state == CommodityDiscard::STATE_FINISHED) {
            throw new LogicException(Helper::trans('b-task-commodity-discard-cancel.do-job.already-finished', ['id' => $targetId]));
        }
        $commodityDiscard->cancel();
        return 1;
    }
}
