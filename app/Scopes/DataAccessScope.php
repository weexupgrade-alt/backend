<?php

namespace App\Scopes;

use App\AdminUser;
use App\BulkCommodity;
use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseHandleItem;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class DataAccessScope implements Scope
{
    /**
     * 把约束加到 Eloquent 查询构造中。
     *
     * 数据访问过滤器
     * 对满足一定条件的数据访问进行限制
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $builder
     * @param  \Illuminate\Database\Eloquent\Model  $model
     * @return void
     */
    public function apply(Builder $builder, Model $model)
    {
        if (\App::runningInConsole() || !starts_with(\Route::currentRouteName(), 'admin')) {
            return;
        }

        $userIDs = AdminUser::ownUsers();
        $currentWarehouse = $this->currentWarehouse($builder);
        $isUserClass = get_class($model) == User::class;
        $isUserOrCommodityClass = in_array(get_class($model), [User::class, Commodity::class, BulkCommodity::class]);
        $key = $isUserClass ? "id" : "user_id";

        $schema = $model->getConnection()->getSchemaBuilder();
        $table = $model->getTable();

        $hasUserID = $schema->hasColumn($table, "user_id");

        // 非客户表，且不关联客户id，无筛选，直接返回
        if (!$isUserClass && !$hasUserID) {
            return;
        }

        // true: 不限制数据访问，全数据返回
        // false: 「向下」判断是否限制按仓库访问
        if ($this->hasFullDataAccess($model, $currentWarehouse)) {
            return;
        }

        // true: 限制按仓库访问，筛选仓库可看的客户或产品数据返回
        // false: 不限制按仓库访问，「向下」按客户归属筛选数据返回
        if ($this->hasWarehouseDataAccess($model)) {
            // 如果是产品或者客户，根据handleItems筛选该仓库里出现过的产品或客户，或者归属当前admin的产品或客户
            // 否则，根据handleItems里包含的在该仓库出现过的userId筛订单
            if ($isUserOrCommodityClass) {
                $permissions = $this->warehouseDataFilters($currentWarehouse);
                $builder->where(function ($query) use ($key, $currentWarehouse, $permissions, $userIDs) {
                    $query->whereHas("handleItems", function ($query) use ($currentWarehouse, $permissions) {
                        $query->where("warehouse_id", $currentWarehouse)
                            ->whereIn("permission", $permissions);
                    })->orWhereIn($key, $userIDs);
                });
                return;
            } else {
                $userIDs = array_merge($userIDs, WarehouseHandleItem::ownUsers($currentWarehouse));
            }
        }

        $builder->whereIn($key, $userIDs);
    }

    private function hasFullDataAccess($model, $warehouse)
    {
        if (!method_exists($model, "hasFullDataAccess")) {
            return true;
        }

        return $model->hasFullDataAccess($warehouse);
    }

    private function hasWarehouseDataAccess($model)
    {
        if (!method_exists($model, "hasWarehouseDataAccess")) {
            return false;
        }

        return $model->hasWarehouseDataAccess();
    }

    private function currentWarehouse(Builder $builder)
    {
        $current = Commodity::currentWarehouse();
        $wheres = $builder->getQuery()->wheres;
        foreach ($wheres as $where) {
            if (isset($where["column"]) && $where["column"] == "warehouse_id" && !empty($where["value"])) {
                $current = $where["value"];
                break;
            }
        }
        return Warehouse::find($current);
    }

    private function warehouseDataFilters($warehouse)
    {
        $permissions = AdminUser::ownPermissions($warehouse);
        return collect($permissions)->filter(function ($value, $key) {
            return ends_with($value, '.users-access') || ends_with($value, '.commodities-access') || ends_with($value, '.bulk-commodities-access');
        })->all();
    }
}
