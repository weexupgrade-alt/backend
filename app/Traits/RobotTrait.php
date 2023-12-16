<?php

namespace App\Traits;

use LogicException;
use Illuminate\Support\Str;

trait RobotTrait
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
        $reserve = config('robot_tote_label')['reserve'];
        if (self::configMatching($reserve, $barcode)) {
            throw new LogicException("商品条码{$barcode}已经被占用");
        }
    }
}
