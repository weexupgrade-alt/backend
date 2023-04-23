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

    /*
     * 扣费时，如果用户没有余额，则导致测试失败，可以由此给用户增加余额
     */
    public function getBalance()
    {
        $this->balance = 10000;
        $this->save();
    }
}
