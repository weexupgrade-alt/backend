<?php

namespace App\Console\Commands\GreySplit;

use App\DimensionConverter;
use App\Exceptions\ChargeException;
use App\Helper;
use App\Services\Charge\ChargeItem;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CalcMoneyCommand extends Command
{
    protected $signature = 'calc:money';

    protected $description = '计算少扣的钱';

    private function calcVolume($volumeOfMeter, $count)
    {
        // 体积换算 cm转换成m. 精度取小数4位
        $originVolume = sprintf("%f", $volumeOfMeter);
        // 体积计算，不足0.001立方米按0.001立方米计算
        $volume = ceil($originVolume * 1000)  / 1000;
        // 计算总体积 ，不足1立方米的按1立方米算
        $totalVolume = ceil($volume * $count);

        return [$originVolume, $volume, $totalVolume];
    }


    public function handle()
    {
        $batches = WarehousesStorageCommodity::where('mounted_count', '>', 0)->where("created_at", ">=", "'2022-03-28 15:21:34'")->get();

        $money = 0;
        //取到所有的批次
        foreach ($batches as $batch) {

            // 货型
            $commodity = $batch->commodity;
            $commodityType = $commodity->getCommodityType();
            // 库龄
            $putOnDays = $batch->putOnDays() - 1; //要计算昨天的
            // 获取当前库龄所处的价格区间
            $putOnDayRange = $batch->getCurrentPrice(true);
            // 库存
            $count = $batch->mounted_count;

            $discount = $batch->getStorageChargeDiscount("{$commodityType}.{$putOnDayRange}");
            $discount = 1;

            list($originVolume, $volume, $totalVolume) = $this->calcVolume($commodity->volume('m', 4), $count);

            $originPrice = $batch->getCurrentPrice();
            $charge = round($originPrice * $totalVolume, 2);
            $final_price = $charge * $discount;

            $log = "当前批次:{$batch['id']}, 产品id: {$commodity['id']}, 数量:{$count}, 库龄：{$putOnDays} 体积:{$totalVolume}, 单价:{$originPrice}, 原价格:
                    {$charge} ,折扣{$discount}，最终价格{$final_price}";
            \App\Helper::writeLog("calc_money", $log);
            var_dump($log);
            $money += $final_price;
        }
        var_dump($money);
        \App\Helper::writeLog("calc_money", $money);
        exit;
    }
}
