<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\PackingMaterial
 *
 * @property int $id
 * @property string $name
 * @property float $charge
 * @property float $length
 * @property float $width
 * @property float $height
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property float $weight
 * @property string|null $barcode
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $full_barcode
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereBarcode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereLength($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\PackingMaterial whereWidth($value)
 * @mixin \Eloquent
 */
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
