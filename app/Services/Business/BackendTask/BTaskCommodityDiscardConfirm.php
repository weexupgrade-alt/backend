<?php

namespace App\Services\Business\BackendTask;

use App\CommodityDiscard;
use App\Exceptions\LogicException;
use App\Helper;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class BTaskCommodityDiscardConfirm extends BackendTaskService
{
    public const TYPE = 'commodity_discard_confirm';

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
            throw new LogicException(Helper::trans('backend-task.commodity-discard-confirm.not-found', ['id' => $targetId]));
        }
        if ($commodityDiscard->state != CommodityDiscard::STATE_DRAFT) {
            throw new LogicException(Helper::trans('backend-task.commodity-discard-confirm.invalid-state', ['id' => $targetId]));
        }

        $commodityDiscard->confirm();
        return 1;
    }
}
