<?php

namespace App;

use App\Services\Business\Inventory\CurrentWarehouse;
use App\Services\Global\SequinModelGlobalCaching\SequinModelGlobalCacheable;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\PackingMaterial
 *
 * @property int $id
 * @property string $chinese_name 中文名称
 * @property string $english_name 英文名称
 * @property string|float $charge
 * @property string|float $length
 * @property string|float $width
 * @property string|float $height
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|float $weight
 * @property string|null $barcode
 * @property string|null $type
 * @property string $currency 多币种参数
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $full_barcode
 */
class PackingMaterial extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    use SequinModelGlobalCacheable;

    /**
     * 配置全局缓存查询支持的字段。默认已有主键
     * @var array|string[]|null
     */
    protected array|null $globalCacheKeyColumns = [];

    public const BARCODE_PREFIX = '[PKG]';
    public const TYPE_OTHER = 'other';

    protected $fillable = [
        'chinese_name',
        'english_name',
        'charge',
        'length',
        'width',
        'height',
        'weight',
        'barcode',
        'type',
        'currency'
    ];

    protected $appends = [
        'full_barcode',
        'name',
        'warehouse_stock',
        'packing_material_stocks_id'
    ];

    protected $hidden = [
        'stocks',
        'stock'
    ];

    public function getFullBarcodeAttribute()
    {
        $rawBarcode = $this->attributes['barcode'];

        if ($rawBarcode) {
            return static::BARCODE_PREFIX . $rawBarcode;
        }

        return null;
    }


    /**
     * @return string
     */
    public function getNameByLanguage()
    {
        $language = app()->getLocale();
        if ($language === 'en_US' && $this->english_name) {
            return $this->english_name;
        }
        return $this->chinese_name;
    }

    public function getNameAttribute()
    {
        return $this->getNameByLanguage();
    }

    /**
     * 包材库存关系
     * 按仓库维度维护包材库存记录
     */
    public function stocks()
    {
        return $this->hasMany(PackingMaterialStock::class, 'packing_material_id');
    }

    public function stock()
    {
        return $this->hasOne(PackingMaterialStock::class, 'packing_material_id')
            ->where('warehouse_id', Commodity::currentWarehouse());
    }

    public function getWarehouseStockAttribute()
    {
        $one = $this->getRelationValue('stock');
        return (int)($one->quantity ?? 0);
    }

    public function getPackingMaterialStocksIdAttribute()
    {
        $one = $this->getRelationValue('stock');
        return (int)($one->id ?? 0);
    }

    protected static function booted()
    {
        static::created(function (PackingMaterial $material) {
            // 创建包材库存记录
            $warehouses = Warehouse::all();
            foreach ($warehouses as $warehouse) {
                PackingMaterialStock::create([
                    'packing_material_id' => $material->id,
                    'warehouse_id' => $warehouse->id,
                    'quantity' => 0,
                ]);
            }
        });
    }
}
