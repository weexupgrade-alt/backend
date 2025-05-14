<?php

namespace App\Services\Global\SysLock;

class LockDefine
{
    public const TYPE_BACKEND_TASK_USER = 'BACKEND_TASK_USER';
    public const TYPE_BACKEND_TASK_ENDED = 'BACKEND_TASK_ENDED';
    public const TYPE_BACKEND_TASK_EARLY_WARNING = 'BACKEND_TASK_EARLY_WARNING';

    public const TYPE_INVENTORY_ORDER_CHECKING = 'INVENTORY_ORDER_CHECKING';

    public static function backendTaskUser($user)
    {
        return static::TYPE_BACKEND_TASK_USER . '|' . $user->getMorphClass() . '|' . $user->id;
    }

    public static function backendTaskEnded($taskId)
    {
        return static::TYPE_BACKEND_TASK_ENDED . '|' . $taskId;
    }

    public static function backendTaskEarlyWarning($taskId)
    {
        return static::TYPE_BACKEND_TASK_EARLY_WARNING . '|' . $taskId;
    }

    public static function invOrderChecking($orderId)
    {
        return static::TYPE_INVENTORY_ORDER_CHECKING . '|' . $orderId;
    }
}
