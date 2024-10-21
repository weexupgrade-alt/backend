<?php

namespace App\Services\BackendTask;

use App\BulkCommodityDiscard;
use App\Exceptions\LogicException;
use Illuminate\Database\Eloquent\Builder;
use App\User;

// 废弃
// class BTaskBulkCommodityDiscardCancel extends BackendTaskService
// {
    // public const TYPE = 'bulk_commodity_discard_cancel';

    // protected static $type = self::TYPE;

    // protected static $targetType = BulkCommodityDiscard::class;

    // protected static $userType = User::class;

    // protected function validAndInitData(array $originTargets, $user, array $originParams): array
    // {
    //     return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    // }

    // public static function validTargetsQuery(Builder $query)
    // {
    //     return '';
    // }

    // protected function doJob($targetId, &$target): int
    // {
    //     $commodityDiscard = BulkCommodityDiscard::find($targetId);
    //     if (empty($commodityDiscard)) {
    //         throw new LogicException('未找到订单:' . $targetId);
    //     }
    //     if ($commodityDiscard->state == BulkCommodityDiscard::STATE_FINISHED) {
    //         throw new LogicException('弃置订单ID：' . $targetId . '，已完成，不能取消');
    //     }
    //     $commodityDiscard->delete();
    //     return 1;
    // }
// }
