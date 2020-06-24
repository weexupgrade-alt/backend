<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

class PackingMaterial extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    const BARCODE_PREFIX = '[PKG]';

    protected $fillable = [
        'name',
        'charge',
        'length',
        'width',
        'height',
        'weight',
        'barcode',
    ];

    protected $appends = ['full_barcode'];

    public function getFullBarcodeAttribute()
    {
        $rawBarcode = $this->attributes['barcode'];

        if ($rawBarcode) {
            return static::BARCODE_PREFIX . $rawBarcode;
        }

        return null;
    }
}
