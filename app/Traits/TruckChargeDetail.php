<?php

namespace App\Traits;

use App\Exceptions\LogicException;
use Carbon\Carbon;

trait TruckChargeDetail
{
    public function checkDetails($input = [])
    {
        if (empty($this->chargeTable)) {
            return $this;
        }
        if (isset($this->chargeTable['chargeTable'])) {
            throw new LogicException("格式不正确");
        }
        $all = self::getChargeDetails();
        $names = array_column($all, 'name');
        $mutex = [];
        $table = [];

        foreach ($this->chargeTable as $item) {
            $key = $item['name'];
            $found = array_search($key, $names);
            if (false === $found) {
                throw new LogicException("未找到费用项目: $key");
            }
            $tmp = $all[$found];
            if (in_array($key, $mutex)) {
                throw new LogicException("当前扣费项目{$tmp['cn']}与已有项目冲突");
            }
            if ($item['final'] > 0) {
                if ($tmp['price'] > 0 && isset($item['amount']) && $item['amount'] > 0) {
                    if ($item['amount'] * $tmp['price'] != $item['final']) {
                        throw new LogicException("当前扣费项目{$tmp['cn']}总价有误");
                    }
                    $tmp['amount'] = intval($item['amount']);
                }
                $tmp['final'] = round($item['final'], 2);
                $mutex = array_merge($mutex, $tmp['mutex']);
                // 只显示 当前扣费项目
                $table[] = $tmp;
            }
        }
        $this->chargeTable = $table;
        return $this;
    }
    public function getPrice()
    {
        $sum = '0';
        foreach ($this->chargeTable as $item) {
            $sum = bcadd($sum, strval($item['final']), 2);
        }
        return floatval($sum);
    }

    public function formInvoice($mode)
    {
        $invoices = [];
        foreach ($this->chargeTable as $item) {
            $name = $item['name'];
            if (starts_with($name, 'TRUCK_OVERWEIGHT')) {
                $name = 'TRUCK_OVERWEIGHT';
            }
            if (starts_with($name, 'TRUCK_HAZMATSURCHARGE')) {
                $name = 'TRUCK_HAZMATSURCHARGE';
            }
            $invoices[] = [
                "name" => $name,
                "plan_amount" => $item['final'],
                "charged_at" => Carbon::now("UTC"),
                "identifier_type" => (string)self::class,
                "identifier" => $this->id,
                "mode" => $mode,
            ];
        }
        return $invoices;
    }
    public function formChargeDetail()
    {
        $detail = '卡车服务扣费,';
        foreach ($this->chargeTable as $item) {
            $detail .= $item['cn'];
            $detail .= ":";
            $detail .= $item['final'];
            $detail .= ",";
        }
        return rtrim($detail, ',');
    }

    public static function getChargeDetails()
    {
        return config('truck_charge_details');
    }
}
