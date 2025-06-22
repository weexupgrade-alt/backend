<?php

namespace App;

/**
 * 2025-06-12 暂时保留此类。注意：后续不能直接使用此类。确认无使用的地方后，会清理掉此类
 * WeightConvert类已改成trait 重量转换变成渠道抽象类的内置函数
 */
class WeightConverter
{
    use \App\Traits\WeightConverterTrait;

    public function __construct($weight, $unit)
    {
        Helper::deprecatedLog("app/WeightConverter");
        $this->originWeight = $weight;
        $this->originUnit = $unit;
    }
}
