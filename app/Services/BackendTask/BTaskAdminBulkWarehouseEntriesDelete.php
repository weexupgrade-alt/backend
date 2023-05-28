<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\BulkWarehouseEntry;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Database\Eloquent\Builder;

class BTaskAdminBulkWarehouseEntriesDelete extends BackendTaskService
{
    public const TYPE = 'admin_bulk_warehouse_entries_delete';

    protected static $type = self::TYPE;

    protected static $targetType = BulkWarehouseEntry::class;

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
                if (in_array($where["value"], BulkWarehouseEntry::adminCanDeleteStates())) {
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

        $query = BulkWarehouseEntry::query();
        $entry = $query->find($entryId);

        if (!$entry) {
            //算任务结束。
            null;
        } elseif (!in_array($entry->state, BulkWarehouseEntry::adminCanDeleteStates())) {
            throw new LogicException('该入库单的当前状态已不允许删除。');
        } else {
            $entry->delete();
        }

        return 1;
    }
}
