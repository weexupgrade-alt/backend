<?php

namespace App\Services\Business\Charge;

use App\Exceptions\LogicException;
use App\Helper;

class ChargeItem
{
    protected $base;
    protected $name;
    protected $operation;
    protected $addtion;
    protected $logMeta;

    public static function fromArray($arr)
    {
        return new static($arr['name'], $arr['base'], $arr['operation'], $arr['addtion'], $arr['logMeta']);
    }

    public function __construct($name, $base, $operation = [], $addtion = [], $logMeta = [])
    {
        $this->name = $name;
        $this->base = $base;
        $this->operation = $operation;
        $this->addtion = $addtion;
        $this->logMeta = $logMeta;
    }

    public function name()
    {
        return $this->name;
    }

    public function base()
    {
        return $this->base;
    }

    public function price()
    {
        $operation = null;
        $amount = $this->base;
        $addtionAmount = 0;

        if (isset($this->operation['discount'])) {
            $operation = $this->operation['discount'];
        }

        if (isset($this->operation['rate'])) {
            $operation = $this->operation['rate'];
        }

        if (isset($this->addtion) && is_array($this->addtion)) {
            foreach ($this->addtion as $addtion) {
                $addtionAmount += (is_numeric($addtion['price']) ? $addtion['price'] : 0);
            }
        }

        if ($operation && ($operation['value'] || $operation['value'] === 0 || $operation['value'] === "0")) {
            return $this->calcPrice($amount, $operation['operator'], $operation['value']) + $addtionAmount;
        } else {
            return $amount + $addtionAmount;
        }
    }

    public function setAddtion($addtion)
    {
        $this->addtion = $addtion;
    }

    public function toArray($append = [])
    {
        return array_merge([
            'name' => $this->name,
            'base' => $this->base,
            'operation' => $this->operation,
            'addtion' => $this->addtion,
            'logMeta' => $this->logMeta,
            'price' => round($this->price(), 2),
        ], $append);
    }

    public function calcPrice($base, $operator, $participator)
    {
        switch ($operator) {
            case '+':
                return $base + $participator;
                break;
            case '-':
                return $base - $participator;
                break;
            case '*':
                return round($base * $participator, 2);
                break;
            case '/':
                return round($base / $participator, 2);
                break;
            default:
                throw new LogicException(Helper::trans('business.charge.charge-item.unsupported-operator', [
                    'operator' => $operator
                ]));
        }
    }
}
