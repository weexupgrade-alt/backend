<?php

namespace App\Traits;

trait WeightConverterTrait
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

    public function setFromWeightAndUnit($weight, $unit): self
    {
        $this->originWeight = $weight;
        $this->originUnit = $unit;
        return $this;
    }

    public function getWeightInUnit($unit, $miss = false)
    {
        if ($unit == $this->originUnit) {
            return $this->originWeight;
        }

        $factor = $this->conversionTable[$this->originUnit][$unit];
        if (!$factor) {
            throw new \Exception("Unsupported unit conversion {$this->originUnit} to {$unit}");
        }

        if ($miss) {
            return $this->originWeight * $factor;
        }

        return $this->ceilDec($this->originWeight * $factor, 1);
    }

    public function ceilDec($v, $precision)
    {
        $c = pow(10, $precision);
        return ceil($v * $c) / $c;
    }
}
