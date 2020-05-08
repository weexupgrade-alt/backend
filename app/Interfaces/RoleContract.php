<?php

namespace App\Interfaces;

interface RoleContract
{
    public function isSuperAdmin();

    public function permissions($warehouseId);

    public function hasPermission($permission, $warehouseId);
}
