<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property integer $id
 * @property String $barCode
 * @property String $weight
 * @property String $length
 * @property String $width
 * @property String $height
 * @property Bool $need_measure
 * @property String $barCode
 * @property String $platformSKUs
 * @property String $platformBarCodes
 */
class UniqueCommodity extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $table = 'unique_commodities';

    protected $fillable = [
        'SKU',
        'barCode',
        'declareEnglishName',
        'declareChineseName',
        'description',
        'declareValue',
        'weight',
        'width',
        'length',
        'height',
        'platformSKU',
        'hsCode',
        'provenance',
        'hasBattery',
        'state',
        'image',
        'url',
        'category_id',
        'user_id',
        'lower_than',
        'warehouse_id',
        'need_measure',
    ];

    public function scopeBySKU(Builder $query, $SKU)
    {
        if (is_array($SKU)) {
            return $query->whereIn('SKU', $SKU)->orWhereIn('barCode', $SKU);
        }
        return $query->where('SKU', 'like', '%' . $SKU . '%')->orWhere('barCode', 'like', '%' . $SKU . '%');
    }
}
