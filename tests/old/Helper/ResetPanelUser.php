<?php

namespace Tests\old\Helper;

use App\Models\UserPanel\User;

/**
 * Trait ResetPanelUser
 * @package Tests\Helper
 * @wuhuaji
 * 重置用户面板的用户表
 */
trait ResetPanelUser
{
    private $user;

    public function resetPanelUser()
    {
        User::truncate();
    }
}
