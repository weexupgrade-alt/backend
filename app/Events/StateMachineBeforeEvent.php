<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StateMachineBeforeEvent
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    // 模型数据
    public $model;

    // 模型名称
    public $modelName;

    // 变更前的状态
    public $fromState;

    // 变更后的状态
    public $toState;

    public function __construct($model, $modelName, $fromState, $toState)
    {
        $this->model = $model;
        $this->modelName = $modelName;
        $this->fromState = $fromState;
        $this->toState = $toState;
    }
}
