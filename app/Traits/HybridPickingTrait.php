<?php

namespace App\Traits;

use Illuminate\Support\Str;
use LogicException;

trait HybridPickingTrait
{
    public static function configMatching($config, $string)
    {
        foreach ($config as $regex) {
            if (Str::of($string)->test($regex)) {
                return true;
            }
        }
        return false;
    }
    public static function checkBarcodeIsReserve($barcode)
    {
        // 混合拣货服务与机器人共用料箱配置
        $reserve = config('robot_tote_label')['reserve'];
        if (self::configMatching($reserve, $barcode)) {
            throw new LogicException("商品条码{$barcode}已经被占用");
        }
    }
}
