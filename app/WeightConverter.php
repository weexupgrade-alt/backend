<?php

namespace App;

class WeightConverter
{
    protected $originWeight;
    protected $originUnit;

    protected $conversionTable = [
        'g' => [
            'kg' => 0.001,
            'oz' => 0.0353,
            'lb' => 0.0022,
        ],
        'lb' => [
            'g' => 453.59237,
        ],
    ];

    public function __construct($weight, $unit)
    {
        $this->originWeight = $weight;
        $this->originUnit = $unit;
    }

    public function getWeightInUnit($unit)
    {
        if ($unit == $this->originUnit) {
            return $this->originWeight;
        }

        $factor = $this->conversionTable[$this->originUnit][$unit];
        if (!$factor) {
            throw new \Exception("Unsupported unit conversion {$this->originUnit} to {$unit}");
        }

        return $this->ceil_dec($this->originWeight * $factor, 1);
    }

    public function ceil_dec($v, $precision)
    {
        $c = pow(10, $precision);
        return ceil($v * $c) / $c;
    }
}
