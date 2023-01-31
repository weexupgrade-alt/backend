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
     * 将 extra_price 数组转换为 ChargeItem
     * 根据传入的type,用于获得: 超长附加费、超重附加费、超大件附加费中的一个
     */
    public static function getOverPriceByType($extraData, $type)
    {
        //初始化为 0
        $chargeItemBig = new ChargeItem(ChargeManager::CHARGE_NAME_OVER_BIG, 0);
        $chargeItemWeight = new ChargeItem(ChargeManager::CHARGE_NAME_OVER_WEIGHT, 0);
        $chargeItemLong = new ChargeItem(ChargeManager::CHARGE_NAME_OVER_LONG, 0);

        if (isset($extraData['over_long_weight']) && $extraData['over_long_weight']){ // 超大件附加费
            $chargeItemBig =  new ChargeItem(ChargeManager::CHARGE_NAME_OVER_BIG, $extraData['extra_price']);
        }
        if (isset($extraData['over_weight']) && $extraData['over_weight']){ // 超重附加费
            //超重附加费，必须在 超大件附加费 为0的情况下才能计算，因为是互斥的
            if ($chargeItemBig->base() == 0) {
                $chargeItemWeight = new ChargeItem(ChargeManager::CHARGE_NAME_OVER_WEIGHT, $extraData['extra_price']);
            }
        }
        if (isset($extraData['over_long']) && $extraData['over_long']){ // 超长附加费
            // 超长附加费，必须在 超大件附加费 和 超重附加费 为 0 的情况下才能计算，因为是互斥的
            if ($chargeItemBig->base() == 0 && $chargeItemWeight->base() == 0) {
                $chargeItemLong = new ChargeItem(ChargeManager::CHARGE_NAME_OVER_LONG, $extraData['extra_price']);
            }
        }

        switch ($type) {
            case ChargeManager::CHARGE_NAME_OVER_BIG:
                return $chargeItemBig;
            case ChargeManager::CHARGE_NAME_OVER_WEIGHT:
                return $chargeItemWeight;
            case ChargeManager::CHARGE_NAME_OVER_LONG:
                return $chargeItemLong;
            default:
                throw new LogicException('Unsupported type');
        }

    }

}
