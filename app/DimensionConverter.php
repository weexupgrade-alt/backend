<?php

namespace App;

class DimensionConverter
{
    protected $originDimension;
    protected $originUnit;

    protected $conversionTable = [
        'cm' => [
            'm' => 0.01,
            'in' => 0.393700787,
        ],
        'in' => [
            'cm' => 2.54,
        ]
    ];

    public function __construct($dimension, $unit)
    {
        $this->originDimension = $dimension;
        $this->originUnit = $unit;
    }

    public function getDimensionInUnit($unit, $prec = 1)
    {
        if ($this->originUnit == $unit) {
            return $this->originDimension;
        }

        $factor = $this->conversionTable[$this->originUnit][$unit];
        if (!$factor) {
            throw new \Exception("Unsupported unit conversion {$this->originUnit} to {$unit}");
        }

        return round($this->originDimension * $factor, $prec);
    }

    public function __toString()
    {
        return json_encode([$this->originDimension, $this->originUnit]);
    }
}
