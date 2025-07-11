<?php

namespace App\Services\Business;

use App\Interfaces\RoleUserContract;

class HomePermissionGuard
{
    protected $user;

    public function __construct(RoleUserContract $user = null)
    {
        $this->user = $user;
    }

    public function can($permission, $currentWarehouse = null)
    {
        if (is_null($this->user)) {
            return false;
        }

        return $this->user->can($permission, $currentWarehouse);
    }

    public function getUser()
    {
        return $this->user;
    }
}
