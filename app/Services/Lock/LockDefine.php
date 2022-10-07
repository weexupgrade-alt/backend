<?php

namespace App\Services\Lock;

class LockDefine {

    CONST TYPE_BACKEND_TASK_USER = 'BACKEND_TASK_USER';
    CONST TYPE_BACKEND_TASK_ENDED = 'BACKEND_TASK_ENDED';

    CONST TYPE_INVENTORY_ORDER_CHECKING = 'INVENTORY_ORDER_CHECKING';

    public static function backendTaskUser($user) {
        return static::TYPE_BACKEND_TASK_USER . '|' . $user->getMorphClass() . '|' . $user->id;
    }

    public static function backendTaskEnded($taskId) {
        return static::TYPE_BACKEND_TASK_ENDED . '|' . $taskId;
    }

    public static function invOrderChecking($orderId) {
        return static::TYPE_INVENTORY_ORDER_CHECKING . '|' . $orderId;
    }
}
