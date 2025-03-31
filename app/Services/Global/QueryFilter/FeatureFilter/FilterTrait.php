<?php

namespace App\Services\Global\QueryFilter\FeatureFilter;

use App\Warehouse;
use Illuminate\Support\Facades\Auth;

trait FilterTrait
{
    /**
     * 获取当前登录用户对应的user对象
     * @return \App\User|\App\AdminUser|null
     */
    private function getAuth()
    {
        // host与client都有账号在线，以host的仓库归属为准
        if (Auth::guard('admin')->check()) {
            return Auth::guard('admin')->user();
        } elseif (Auth::check()) {
            return Auth::user();
        }
        return null;
    }

    /**
     * 获取当前请求里对应的所有仓库ID
     * @return array
     */
    private function getRequestWarehouseId(): array
    {
        $warehouseIds = [];
        $warehouseId = $this->request->input('warehouse_id');
        if (!empty($warehouseId)) {
            $warehouseIds[] = intval($warehouseId);
        } else {
            $warehouseId = $this->request->input('warehouseId');
            if (!empty($warehouseId)) {
                $warehouseIds[] = intval($warehouseId);
            }
        }
        $warehouseId = $this->getAuth()?->default_warehouse ?? 1;
        if (!empty($warehouseId)) {
            $warehouseIds[] = $warehouseId;
        }
        return $warehouseIds;
    }

    /**
     * 过滤对应币种
     * @param array $currencys
     * @return bool
     */
    private function filterCurrency(array $currencys = []): bool
    {
        if (!empty($currencys)) {
            $warehouseIds = $this->getRequestWarehouseId();
            if (!empty($warehouseIds)) {
                $warehouseCurrency = Warehouse::query()
                    ->whereIn("id", $warehouseIds)
                    ->get()->pluck("currency");
                if (!empty(array_intersect($warehouseCurrency->toArray(), $currencys))) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * 过滤对应仓库
     * @param array $warehouseIds
     * @return bool
     */
    private function filterWarehouseId(array $warehouseIds = []): bool
    {
        if (!empty($warehouseIds)) {
            if (!empty(array_intersect($this->getRequestWarehouseId(), $warehouseIds))) {
                return true;
            }
        }
        return false;
    }

    /**
     * 过滤对应用户
     * @param array $userIds
     * @return bool
     */
    private function filterUserId(array $userIds = []): bool
    {
        if (!empty($userIds)) {
            $userId = $this->getAuth()?->id;
            if (in_array($userId, $userIds)) {
                return true;
            }
        }
        return false;
    }
}
