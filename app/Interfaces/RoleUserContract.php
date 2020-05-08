<?php
namespace App\Interfaces;

interface RoleUserContract
{
    public function isSuperAdmin();

    public function can($ability, $arguments=[]);

    public function hasPermission($permission);
}
