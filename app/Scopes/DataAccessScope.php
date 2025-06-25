<?php

namespace App\Scopes;

use App\AdminUser;
use App\Commodity;
use App\DataSchema;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\User;
use App\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class DataAccessScope implements Scope
{
    /**
     * 把约束加到 Eloquent 查询构造中。
     *
     * 数据访问过滤器
     * 对满足一定条件的数据访问进行限制
     *
     * @param \Illuminate\Database\Eloquent\Builder $builder
     * @param \Illuminate\Database\Eloquent\Model $model
     * @return void
     */
    public function apply(Builder $builder, Model $model)
    {
        if (\App::runningInConsole() || !starts_with(\Route::currentRouteName(), 'admin')) {
            return;
        }

        $userIDs = AdminUser::ownUsersFromPool();
        $currentWarehouse = $this->currentWarehouse($builder);
        $isUserClass = get_class($model) == User::class;
        // $isUserOrCommodityClass = in_array(get_class($model), [User::class, Commodity::class,]);
        $key = $isUserClass ? "id" : "user_id";
        $key = $model->getTable() . '.' . $key;

        $hasUserID = DataSchema::hasColumn($model, "user_id", true);

        // 非客户表，且不关联客户id，或者「仓库-产品关联」，「仓库-客户关联」表无筛选，直接返回
        if (
            (!$isUserClass && !$hasUserID)
            || in_array(get_class($model), [WarehouseCommodity::class, WarehouseUser::class])
        ) {
            return;
        }

        //生产环境跑Cypress，指定测试管理员专用账号。通过配置归属账号来限制此管理员的更多的数据访问
        //https://github.com/zipto/backend-app/issues/3481
        /** @var \App\AdminUser $user */
        $user = \Auth::guard('admin')->user();
        $cypressTestUserID = env('CYPRESS_TEST_USER_IDS');
        if ($cypressTestUserID) {
            $cypressTestUserIDs = explode(',', $cypressTestUserID);
            if ($user && in_array($user->id, $cypressTestUserIDs)) { /** @phpstan-ignore-line */
                $builder->whereIn($key, $userIDs);
                return;
            }
        }

        // true: 不限制数据访问，全数据返回
        // false: 「向下」判断是否限制按仓库访问
        if ($this->hasFullDataAccess($model, $currentWarehouse)) {
            return;
        }

        // User、Commodity
        // true: 限制按仓库访问，筛选仓库可看的客户或产品数据返回
        // false: 不限制按仓库访问，「向下」按客户归属筛选数据返回
        // $permissions = $this->warehouseDataFilters($currentWarehouse);

        // if ($isUserOrCommodityClass) {
        //     $builder->where(function ($query) use ($key, $currentWarehouse, $permissions, $userIDs) {
        //         $query->whereHas("handleItems", function ($query) use ($currentWarehouse, $permissions) {
        //             $query->where("warehouse_id", $currentWarehouse->id)
        //                 ->whereIn("permission", $permissions);
        //         })->orWhereIn($key, $userIDs);
        //     });
        //     return;
        // }

        $builder->whereIn($key, $userIDs);
        //归属账号导致的索引命中问题，所以此处增加user_id>=min($userIDs)条件来命中索引
        if (in_array(get_class($model), [\App\OutboundOrder::class]) && !empty($userIDs)) {
            $builder->where($key, '>=', min($userIDs));
        }
    }

    private function hasFullDataAccess($model, $warehouse)
    {
        if (!method_exists($model, "hasFullDataAccess")) {
            return true;
        }

        return $model->hasFullDataAccess($warehouse);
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
        return Warehouse::singleton($current);
    }

    // private function warehouseDataFilters($warehouse)
    // {
    //     $permissions = AdminUser::ownPermissions($warehouse);
    //     return collect($permissions)->filter(function ($value, $key) {
    //         return ends_with($value, '.users-access') || ends_with($value, '.commodities-access') || ends_with($value, '.bulk-commodities-access');
    //     })->all();
    // }
}
