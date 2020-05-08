<?php

namespace App\Traits;

use App\Warehouse;

trait Role
{
    public function hasPermission($permission, $warehouseId)
    {
        return in_array($permission, $this->permissions($warehouseId));
    }

    public function whereHasPermission($permission)
    {
        $has = [];
        foreach ($this->permissions as $code => $group) {
            foreach ($group as $pList) {
                foreach ($pList as $p) {
                    if (str_contains($p, $permission)) {
                        $has[] = Warehouse::byCode($code)->id;
                    }
                }
            }
        }

        return $has;
    }
}
