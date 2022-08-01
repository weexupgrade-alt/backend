<?php

namespace App\Services\Lock;

class LockDefine {

    CONST TYPE_BACKEND_TASK_USER = 'BACKEND_TASK_USER';

    public static function backendTaskUser($user) {
        return static::TYPE_BACKEND_TASK_USER . '|' . $user->getMorphClass() . '|' . $user->id;
    }
}
