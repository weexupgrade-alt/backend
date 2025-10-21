<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use Illuminate\Database\Eloquent\Builder;

class BTaskAdminWarehouseEntriesDelete extends BackendTaskService
{
    public const TYPE = 'admin_warehouse_entries_delete';

    protected static $type = self::TYPE;

    protected static $targetType = InboundOrder::class;

    protected static $detailsSelects = ['entryId as target_name'];

    protected static $userType = AdminUser::class;

    protected static $action = 'delete';

    public static function validTargetsQuery(Builder $query)
    {
        $validatedState = false;
        $validatedWarehouse = false;

        $wheres = $query->getQuery()->wheres;
        foreach ($wheres as $where) {
            if (isset($where["column"]) && $where["column"] == "state" && !empty($where["value"])) {
                if (in_array($where["value"], InboundOrder::adminCanDeleteStates())) {
                    $validatedState = true;
                }
            } elseif (isset($where["column"]) && $where["column"] == "warehouse_id" && !empty($where["value"])) {
                $validatedWarehouse = true;
            }
        }

        if (true !== $validatedState || true !== $validatedWarehouse) {
            Helper::writeLog(static::$logFile, 'validTargetsQuery Query failed:' . $query->toSql());
            throw new \Exception('The Query is not validated to make a task.');
        }
    }

    protected function validAndInitData(array $originTargets, $user, array $originParams): array
    {
        return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    }

    protected function doJob($targetId, &$target): int
    {
        $entryId = $targetId;

        $query = InboundOrder::query();
        $entry = $query->find($entryId);
        if (!$entry) {
            //算任务结束。
            null;
        } elseif (!in_array($entry->state, InboundOrder::adminCanDeleteStates())) {
            throw new LogicException(Helper::trans('task-admin-warehouse-entries-delete.do-job.state-not-allowed-delete'));
        } else {
            /** @var InboundOrder $entry */
            if ($entry->isPlatformOrder()) {
                throw new LogicException(Helper::trans('sf.platform-order-cannot-delete-here'));
            }
            $entry->delete();
        }

        return 1;
    }
}
