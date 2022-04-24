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

    protected $description = '测试精度';

    private function calcVolume($volumeOfMeter, $count)
    {
        // 体积换算 cm转换成m. 精度取小数4位
        $originVolume = sprintf("%f", $volumeOfMeter);
        // 体积计算，不足0.001立方米按0.001立方米计算
        $volume = ceil($originVolume * 1000)  / 1000;
        // 计算总体积 ，精度也是按照 0.001 立方米计算
        $totalVolume = ceil($volume * $count * 1000 ) / 1000;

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
            $putOnDays = $batch->putOnDays(); //要计算昨天的
            // 获取当前库龄所处的价格区间
            $putOnDayRange = $batch->getCurrentPrice(true);
            // 库存
            $count = $batch->mounted_count;

            $discount = 1;

            $volumeOfMeter = $commodity->volume('m', 4);

            list($originVolume, $volume, $totalVolume) = $this->calcVolume($volumeOfMeter, $count);

            $originPrice = $batch->getCurrentPrice();
            $charge = round($originPrice * $totalVolume, 2);
            $final_price = $charge * $discount;

            $volume_with_count = $volume * $count;
            $log = "当前批次:{$batch['id']}, 产品 {$commodity['id']}, 数量:{$count}, 库龄：{$putOnDays} 长：{$commodity->length}cm,宽：{$commodity->width}cm,高：{$commodity->height}cm,原体积：{$originVolume},原体积{$volume}, 总体积:{$volume_with_count}: 计费体积:{$totalVolume}, 单价:{$originPrice}, 仓租: {$final_price}";
            Helper::writeLog("calc_money", $log);
            var_dump($log);
            $money += $final_price;
        }
    }
}
