<?php

namespace App;

use App\Exceptions\LogicException;
use App\Helper;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UniqueCommodity
 *
 * @property integer $id
 * @property String $SKU
 * @property String $barCode
 * @property String $weight
 * @property String $length
 * @property String $width
 * @property String $height
 * @property Bool $need_measure
 * @property String $barCode
 * @property String $platformSKUs
 * @property String $platformBarCodes
 * @property String $deleted_at
 * @property string|null $declareEnglishName
 * @property string|null $declareChineseName
 * @property string|null $description
 * @property string|null $declareValue
 * @property string|null $platformSKU
 * @property string|null $hsCode
 * @property string|null $provenance
 * @property bool|null $hasBattery
 * @property string|null $state
 * @property string|null $image
 * @property string|null $url
 * @property int|null $category_id
 * @property int|null $sorting_count
 * @property int|null $deprecated_storage_count
 * @property int|null $user_id
 * @property int|null $lower_than
 * @property int|null $return_scan
 * @property string|null $shopify_id
 * @property string|null $merged_at
 * @property int|null $merged_commodity_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class UniqueCommodity extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $table = 'commodities';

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
        'deleted_at',
    ];

    public function scopeBySKU(Builder $query, $SKU)
    {
        if (is_array($SKU)) {
            return $query->whereIn('SKU', $SKU)->orWhereIn('barCode', $SKU);
        }
        return $query->where('SKU', 'like', '%' . $SKU . '%')->orWhere('barCode', 'like', '%' . $SKU . '%');
    }

    public static function boot()
    {
        parent::boot();

        self::creating(
            function (UniqueCommodity $model) {
                if (!$model->deleted_at) {
                    // 判断 SKU、barCode 在唯一表是否已存在
                    if (
                        UniqueCommodity::query()
                            ->where('SKU', $model->SKU)
                            ->exists()
                        || UniqueCommodity::query()
                        ->where('barCode', $model->barCode)
                        ->exists()
                    ) {
                        throw  new LogicException(
                            Helper::trans('unique-commodity.creating.sku-or-barcode-exists', [
                                'sku' => $model->SKU,
                                'barcode' => $model->barCode
                            ]),
                            422
                        );
                    }
                }
            }
        );
    }
}
