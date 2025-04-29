<?php

namespace App\Observers;

use App\Exceptions\LogicException;
use App\Helper;
use App\Traits\RoleUser;
use App\User;

class UserDisableObserver
{
    /**
     * @var bool
     */
    private $isSpecialAdmin;

    /**
     * @var bool
     */
    private $isInConsole;


    public function __construct()
    {
        $this->isSpecialAdmin = RoleUser::isSpecialAdmin();
        $this->isInConsole = app()->runningInConsole();
    }

    public function creating($obj)
    {
        $this->onlySpecialAdminCanDealWithDisabledUser($obj);
    }

    public function updating($obj)
    {
        $this->onlySpecialAdminCanDealWithDisabledUser($obj);
    }

    public function deleting($obj)
    {
        $this->onlySpecialAdminCanDealWithDisabledUser($obj);
    }

    public function onlySpecialAdminCanDealWithDisabledUser($obj)
    {
        if ($this->isInConsole) {
            return true;
        }

        // check if the $obj has the user_id field
        if (!isset($obj->user_id) || $obj->user_id < 80000) {
            return true;
        }

        if (User::isDisabledUser($obj->user_id) && !$this->isSpecialAdmin) {
            throw new LogicException(Helper::trans('user-disable-observer.only-special-admin-can-deal-with-disabled-user.user-disabled'));
        }

        return true;
    }
}
