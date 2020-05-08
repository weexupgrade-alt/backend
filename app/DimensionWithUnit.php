<?php

namespace App;

class DimensionWithUnit extends DimensionConverter
{
    public static function dimensionInUnit($dimension, $unit)
    {
        if (!($dimension instanceof DimensionConverter)) {
            // 默认为cm
            $dimension = new static($dimension, 'cm');
        }

        return $dimension->getDimensionInUnit($unit);
    }
}
