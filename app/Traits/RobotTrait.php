<?php

namespace App\Traits;

use App\Helper;
use Illuminate\Support\Str;
use LogicException;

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
            throw new LogicException(Helper::trans('robot.check-barcode-is-reserve.barcode-reserved', [
                'barcode' => $barcode
            ]));
        }
    }
}
