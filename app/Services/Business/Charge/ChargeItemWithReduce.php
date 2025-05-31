<?php

namespace App\Services\Business\Charge;

use App\Exceptions\LogicException;
use App\Helper;

/**
 * 表示累加的 ChargeItem
 */
class ChargeItemWithReduce extends ChargeItem
{
    /**
     * @var array
     * 存放需要累加的子元素，每个子元素需要是 ChargeItem 对象
     */
    protected $subItem = [];


    /**
     * 往 subItem 中添加一个 数组
     * @return void
     */
    public function appendSub($item)
    {
        // 如果 $item 不是 ChargeItem 对象，抛出异常
        if (!($item instanceof ChargeItem)) {
            throw new LogicException(Helper::trans('charge.charge-item-with-reduce.append-sub.invalid-parameter'));
        }
        $this->subItem[] = $item;
    }

    /**
     * @return array
     * 获得所有的 subItem
     */
    public function getSubItem()
    {
        return $this->subItem;
    }

    /**
     * 重写 base 方法， 当需要计算 base 时，对所有的 subItem 进行累加
     */
    public function base()
    {
        // 对所有 subItem 进行累加
        $base  =  array_reduce($this->subItem, function ($carry, $item) {
            return $carry + $item->base();
        }, 0);
        $this->base = round($base, 2);
        return $this->base;
    }

    /**
     * 重写 price 方法， 当需要计算 price 时，对所有的 subItem 进行累加
     */
    public function price()
    {
        // 对所有 subItem 进行累加
        $price = array_reduce($this->subItem, function ($carry, $item) {
            return $carry + $item->price();
        }, 0);
        return round($price, 2); //10.46;
    }

    /**
     * @param $append
     * @return array|array[]|float[]
     * 重写 toArray 方法，当需要转换为数组时，把 subItem 也转换为数组
     */
    public function toArray($append = [])
    {
        $subItems = array_map(function ($item) {
            return $item->toArray();
        }, $this->subItem);
        return parent::toArray([
            'subItem' => $subItems
        ]);
    }
}
