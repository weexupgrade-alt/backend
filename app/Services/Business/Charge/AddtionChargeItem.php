<?php

namespace App\Services\Business\Charge;

class AddtionChargeItem extends ChargeItem
{
    protected $base;
    protected $name;
    protected $operation;
    protected $remark;

    public function __construct($name, $base, $remark = null, $operation = [])
    {
        $this->name = $name;
        $this->base = $base;
        $this->remark = $remark;
        $this->operation = $operation;
    }

    public function toArray($append = [])
    {
        return [
            'name' => $this->name,
            'base' => $this->base,
            'remark' => $this->remark,
            'operation' => $this->operation,
            'price' => $this->price()
        ];
    }
}
