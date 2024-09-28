<?php

namespace App\Services\BackendTask;

use App\BulkCommodityDiscard;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Database\Eloquent\Builder;
use App\AdminUser;

// 废弃
// class BTaskAdminBulkCommodityDiscardFinish extends BackendTaskService
// {
//     public const TYPE = 'admin_bulk_commodity_discard_finish';

//     protected static $type = self::TYPE;

//     protected static $targetType = BulkCommodityDiscard::class;

//     protected static $userType = AdminUser::class;

//     protected function validAndInitData(array $originTargets, $user, array $originParams): array
//     {
//         return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
//     }

//     public static function validTargetsQuery(Builder $query)
//     {
//         return '';
//     }

//     protected function doJob($targetId, &$target): int
//     {
//         $commodityDiscard = BulkCommodityDiscard::find($targetId);
//         if (empty($commodityDiscard)) {
//             throw new LogicException('未找到订单:' . $targetId);
//         }
//         $adminUserId = $this->model->user_id;
//         $commodityDiscard->finish($adminUserId);
//         return 1;
//     }
// }
