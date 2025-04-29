<?php

namespace App\Traits;

use App\Exceptions\LogicException;
use App\Helper;

trait ChargeTable
{
    protected $chargeItemNames = [];
    protected $hashItems = [];
    public function getChargeItem($name)
    {
        $originItem = null;
        foreach ($this->getDefaultChargeItems() as $item) {
            if ($item['name'] == $name) {
                $originItem = $item;
                break;
            }
        }
        $modelTable = $this->getChargeTable();
        foreach ($modelTable as $item) {
            if ($item['name'] == $name) {
                unset($item['price']);
                $originItem = array_merge($originItem, $item);
            }
        }
        if (is_null($originItem)) {
            throw new LogicException(Helper::trans('charge-table.get-charge-item.not-found', ['name' => $name]));
        }
        return $originItem;
    }
    public function getPrice()
    {
        $chargeTable = $this->getChargeTable();
        $sum = '0';
        foreach ($chargeTable as $charge) {
            if (isset($charge['final_price'])) {
                $sum = bcadd((string)$charge['final_price'], $sum, 2);
            }
        }
        return round($sum, 2);
    }
    public function getChargeItemNames()
    {
        if (empty($this->chargeItemNames)) {
            $this->chargeItemNames = array_column($this->getDefaultChargeItems(), 'name');
        }
        return $this->chargeItemNames;
    }

    /**
     * 计算并检查传入的扣费项目与默认项目是否一致
     *
     * @param array $charge 扣费项目
     * @param bool $forceMerge 当计算的总价与传入的总价不一致时,是否强制更新
     */
    public function checkAndMergeItem($charge, $forceMerge = false)
    {
        $names = $this->getChargeItemNames();
        $items = $this->getDefaultChargeItems();
        $search = array_search($charge['name'], $names);
        if (false === $search) {
            throw new LogicException(Helper::trans('charge-table.check-and-merge-item.item-not-found', ['name' => $charge['name']]));
        }
        $ret = $items[$search];
        if (!isset($charge['final_price'])) {
            throw new LogicException(Helper::trans('charge-table.check-and-merge-item.price-not-set', ['chinese-name' => $ret['chinese_name']]));
        }
        $roundFinal = round($charge['final_price'], 2);
        if ($roundFinal < 0) {
            throw new LogicException(Helper::trans('charge-table.check-and-merge-item.price-error', ['chinese-name' => $ret['chinese_name']]));
        }
        $intAmount = 0;
        if (isset($charge['amount'])) {
            $intAmount = intval($charge['amount']);
            if ($intAmount < 0) {
                throw new LogicException(Helper::trans('charge-table.check-and-merge-item.amount-error', ['chinese-name' => $ret['chinese_name']]));
            }
        }
        $calcultedFinal = floatval(bcmul((string)$intAmount, (string)$ret['price'], 2));
        if ($ret['price'] > 0 && $calcultedFinal != $roundFinal) {
            if ($forceMerge) {
                $roundFinal = $calcultedFinal;
            } else {
                throw new LogicException(Helper::trans('charge-table.check-and-merge-item.calculation-error', ['chinese-name' => $ret['chinese_name']]));
            }
        }
        if ($roundFinal == 0) {
            return null;
        }
        $ret['amount'] = max($intAmount, 1);
        $ret['final_price'] = $roundFinal;
        return $ret;
    }

    public function getChargeTable()
    {
        return [];
    }
    public function getDefaultChargeItems()
    {
        return [];
    }
}
