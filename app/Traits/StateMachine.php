<?php

namespace App\Traits;

use App\Helper;
use App\Events\StateMachineAfterEvent;
use App\Events\StateMachineBeforeEvent;
use App\Exceptions\LogicException;
use App\Exceptions\StateMachineException;
use App\StateMachineLog;
use Illuminate\Support\Facades\Event;

trait StateMachine
{
    protected $events;
    protected $states;
    protected $defaultState;

    public function stateLogs()
    {
        return $this->morphMany(StateMachineLog::class, 'logable');
    }

    public function getStates()
    {
        return $this->states;
    }

    public function createMachine($states, $defaultState, $events)
    {
        $this->events = $events;
        $this->states = $states;
        $this->defaultState = $defaultState;

        Event::listen('eloquent.creating: ' . static::class, function ($model) {
            $model->setAttribute($model->stateColumn(), $this->defaultState);
        });
    }

    public function removeCreateEventListen()
    {
        Event::forget('eloquent.creating: ' . static::class);
    }

    public function currentState()
    {
        return $this->getAttribute($this->stateColumn());
    }

    public function changeState($newState, $eventName = null)
    {
        $fromState = $this->currentState();
        $toState = $newState;

        $this->setAttribute($this->stateColumn(), $newState);
        $this->save();

        $log = new StateMachineLog([
            'from' => $fromState,
            'to' => $toState,
            'event' => $eventName
        ]);

        $this->stateLogs()->save($log);
    }

    public function stateColumn()
    {
        return 'state';
    }

    public function isState($state)
    {
        return $this->currentState() == $state;
    }

    public function runEvent($name, $runCallBack = true)
    {
        if (!$this->canRunEvent($name)) {
            throw new LogicException(Helper::trans('state-machine.run-event.cant-run-event', [
                'name' => $name,
                'state' => $this->currentState()
            ]));
        }

        $event = $this->findEvent($name);
        $from = $event['from'];
        $to = $event['to'];

        // 在状态变动之前注册一个事件来进行一些相对应的控制
        event(new StateMachineBeforeEvent($this, static::class, $from, $to));

        if (isset($event['before']) && $runCallBack) {
            call_user_func($event['before']);
        }

        $this->changeState($to, $name);

        if (isset($event['after']) && $runCallBack) {
            call_user_func($event['after']);
        }

        // 在状态变动之后注册一个事件来进行一些相对于的控制
        event(new StateMachineAfterEvent($this, static::class, $from, $to));
    }

    public function canRunEvent($name)
    {
        $event = $this->findEvent($name);
        $fromStates = (array) $event['from'];
        if (in_array($this->currentState(), $fromStates)) {
            return true;
        }

        return false;
    }

    protected function findEvent($name)
    {
        foreach ($this->events as $event) {
            if ($event['name'] == $name) {
                return $event;
            }
        }

        throw new StateMachineException('event not found');
    }
}
