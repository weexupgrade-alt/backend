<?php

namespace App\Services\Global;

class RequestCache
{
    /**
     * 暂存的当前请求的用户状态
     * @var array
     */
    protected array $UserStatus = [];

    public function getUserStatus($userId)
    {
        if (isset($this->UserStatus[$userId])) {
            return $this->UserStatus[$userId];
        }
        return null;
    }

    public function setUserStatus($userId, $status)
    {
        $this->UserStatus[$userId] = $status;
    }
}
