<?php

namespace App\Services\Charge;

use App\Exceptions\LogicException;
use App\Services\Charge\Manager\ChargeManager;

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

    public function toArray()
    {
        return [
            'name' => $this->name,
            'base' => $this->base,
            'operation' => $this->operation,
            'addtion' => $this->addtion,
            'logMeta' => $this->logMeta,
            'price' => round($this->price(), 2),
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


    /**
     * @param $extra
     * @return static
     * 辅助函数，用于将 extra_price 数组转换为 ChargeItem
     * 用于获得: 超长附加费、超重附加费、超大件附加费
     */
    public static function extraDataToChargeItem($extraData)
    {
        if (isset($extraData['over_long_weight']) && $extraData['over_long_weight']){ // 超大件附加费
            return new ChargeItem(ChargeManager::CHARGE_NAME_OVER_BIG, $extraData['extra_price']);
        } elseif (isset($extraData['over_weight']) && $extraData['over_weight']){ // 超重附加费
            return new ChargeItem(ChargeManager::CHARGE_NAME_OVER_WEIGHT, $extraData['extra_price']);
        } elseif (isset($extraData['over_long']) && $extraData['over_long']){ // 超长附加费
            return new ChargeItem(ChargeManager::CHARGE_NAME_OVER_LENGTH, $extraData['extra_price']);
        } else {
            return null;
        }
    }
}
