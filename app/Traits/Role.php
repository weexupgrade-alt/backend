<?php

namespace App\Traits;

use App\Warehouse;

trait Role
{
    public function hasPermission($permission, $warehouse)
    {
        return in_array($permission, $this->getPermissions($warehouse));
    }

    public function getPermissions($warehouse)
    {
        return $this->permissions($warehouse);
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
