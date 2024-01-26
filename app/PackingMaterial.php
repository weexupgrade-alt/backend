<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class PackingMaterial extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    public $cacheFor = 0;
    protected static $flushCacheOnUpdate = true;

    public const BARCODE_PREFIX = '[PKG]';

    protected $fillable = [
        'name',
        'charge',
        'length',
        'width',
        'height',
        'weight',
        'barcode',
        'currency'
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
