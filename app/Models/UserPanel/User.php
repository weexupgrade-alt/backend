<?php

namespace App\Models\UserPanel;

use Illuminate\Database\Eloquent\Model;

/**
 * Class User
 * @package App\Models\UserPanel
 * @author  wuhuaji
 * 对应用户面板的 user表
 */
class User extends Model
{
    protected $connection = "user_panel";
}
