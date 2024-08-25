<?php

namespace App;

use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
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
                            '产品SKU - ' . $model->SKU . ' - 或 barCode - ' . $model->barCode . ' 已存在不能创建唯一产品',
                            422
                        );
                    }
                }
            }
        );
    }
}
