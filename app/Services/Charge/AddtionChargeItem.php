<?php

namespace App\Services\Charge;

class AddtionChargeItem extends ChargeItem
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

    public function toArray()
    {
        return [
            'name' => $this->name,
            'base' => $this->base,
            'operation' => $this->operation,
            'price' => $this->price()
        ];
    }
}
