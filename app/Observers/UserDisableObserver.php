<?php

namespace App\Observers;

use App\Exceptions\LogicException;
use App\Traits\RoleUser;
use App\User;

class UserDisableObserver
{
    /**
     * @var bool
     */
    private $isSpecialAdmin;


    public function __construct()
    {
        $this->isSpecialAdmin = RoleUser::isSpecialAdmin();
    }

    public function creating($obj)
    {
        return $this->onlySpecialAdminCanDealWithDisabledUser($obj);
    }

    public function updating($obj)
    {
        return $this->onlySpecialAdminCanDealWithDisabledUser($obj);
    }

    public function deleting($obj)
    {
        return $this->onlySpecialAdminCanDealWithDisabledUser($obj);
    }

    public function onlySpecialAdminCanDealWithDisabledUser($obj){
        // check if the $obj has the user_id field
        if (!isset($obj->user_id) || $obj->user_id < 80000 ) {
            return true;
        }

        if (User::isDisabledUser($obj->user_id) && !$this->isSpecialAdmin) {
            throw new LogicException("该用户已禁用，操作失败");
        }

        return true;
    }
}
