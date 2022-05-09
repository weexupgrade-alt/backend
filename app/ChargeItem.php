<?php

namespace App;

use App\Exceptions\LogicException;

class ChargeItem
{
    protected $base;
    protected $name;
    protected $operation;

    public function __construct($name, $base, $operation = [])
    {
        $this->name = $name;
        $this->base = $base;
        $this->operation = $operation;
    }

    public function price()
    {
        $operation = null;
        if (isset($this->operation['discount'])) {
            $operation = $this->operation['discount'];
        }

        if (isset($this->operation['rate'])) {
            $operation = $this->operation['rate'];
        }

        if ($operation && ($operation['value'] || $operation['value'] == 0)) {
            return $this->calcPrice($this->base, $operation['operator'], $operation['value']);
        } else {
            return $this->base;
        }
    }

    public function toArray()
    {
        return [
            'name' => $this->name,
            'base' => $this->base,
            'operation' => $this->operation,
            'price' => $this->price()
        ];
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
                throw new LogicException('Unsupported operator');
        }
    }
}
