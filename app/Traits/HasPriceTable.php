<?php

namespace App\Traits;

use App\Exceptions\LogicException;
use App\Services\Business\Charge\Manager\ChargeManager;

trait HasPriceTable
{
    public function getPriceTableAttribute()
    {
        if (isset($this->attributes['price_table']) && $this->attributes['price_table']) {
            return json_decode($this->attributes['price_table'], true);
        } else {
            return $this->getPriceTable();
        }
    }

    public function getPriceTableEngAttribute()
    {
        /** @psalm-suppress UndefinedThisPropertyFetch */
        $priceTable = $this->price_table;
        if (!isset($priceTable['items'])) {
            return $priceTable;
        }
        $map = (array)app('user_panel')->getChargeNameToEngMap();
        $mapKeys = array_keys($map);
        foreach ($priceTable['items'] as &$item) {
            if (in_array($item['name'], $mapKeys)) {
                $item['name'] = $map[$item['name']] ;
            }
        }
        return $priceTable;
    }

    public function getPriceTable($chargeItems = null)
    {
        try {
            if (is_null($chargeItems)) {
                $chargeItems = $this->chargeItems();
            }
        } catch (LogicException $e) {
            return [
                'error' => $e->getMessage(),
                'code' => $e->getCode()
            ];
        }

        $priceTable = [
            'items' => [],
            'sum' => 0
        ];

        foreach ($chargeItems as $chargeItem) {
            $priceTable['items'][] = $chargeItem->toArray();
        }

        foreach ($priceTable['items'] as $key => $priceItem) {
            $priceTable['sum'] += $priceItem['price'] * 100;
        }

        $priceTable['sum'] = $priceTable['sum'] / 100;

        return $priceTable;
    }

    public function getAddtionPriceTableAttribute()
    {
        if (isset($this->attributes['addtion_price_table']) && $this->attributes['addtion_price_table']) {
            $table = json_decode($this->attributes['addtion_price_table'], true);
            $res = [];
            foreach ($table as $key => $item) {
                $res[$key] = array_values($item);
            }
            return $res;
        } else {
            return [];
        }
    }

    public function storeAddtionPrice($chargeName, $addtionName, $addtionPrice, $addtionRemark)
    {
        if (!in_array($chargeName, ChargeManager::supportChargeNames())) {
            throw new \Exception("不支持的保留费用{$chargeName}, 请检查");
        }

        if (!is_numeric($addtionPrice)) {
            throw new \Exception("费用{$addtionPrice}必须为数字, 请检查");
        }

        if (!isset($this->addtion_price_table)) {
            $priceTable = [];
        } else {
            $priceTable = $this->addtion_price_table;
        }

        if (!isset($priceTable[$chargeName])) {
            $priceTable[$chargeName] = [];
        }

        $priceTable[$chargeName][] = ChargeManager::initAddtionChargeItem($addtionName, $addtionPrice, $addtionRemark)->toArray();
        $this->addtion_price_table = $priceTable;
        $this->save();
    }

    public function destroyAddtionPrice($chargeName, $addtionName)
    {
        if (!in_array($chargeName, ChargeManager::supportChargeNames())) {
            throw new \Exception("不支持的保留费用{$chargeName}, 请检查");
        }

        $priceTable = $this->addtion_price_table;

        if (!isset($priceTable[$chargeName])) {
            throw new \Exception("不存在的附加费用, 无法删除");
        }

        foreach ($priceTable[$chargeName] as $key => $chargeItems) {
            if ($chargeItems["name"] == $addtionName) {
                unset($priceTable[$chargeName][$key]);
            }
        }
        $this->addtion_price_table = $priceTable;
        $this->save();
    }
}
