<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\BulkCommodity;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkOutboundOrderDeliveryItem
 *
 * @property int $id
 * @property int $delivery_id
 * @property int $count
 * @property int $commodity_id
 * @property string|null $new_barcode
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\BulkCommodity $commodity
 * @property-read \App\BulkOutboundOrderDelivery $delivery
 * @property-read mixed $barcode
 * @property-read mixed $declare_chinese_name
 * @property-read mixed $declare_english_name
 * @property-read mixed $declare_value
 * @property-read mixed $height
 * @property-read mixed $key
 * @property-read mixed $length
 * @property-read mixed $s_k_u
 * @property-read mixed $weight
 * @property-read mixed $width
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkStorageBoxItem[] $storageItems
 * @property-read int|null $storage_items_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem whereDeliveryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem whereNewBarcode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryItem whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class BulkOutboundOrderDeliveryItem extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    private $inventoryManager = null;

    protected $fillable = ['commodity_id', 'new_barcode', 'count'];

    protected $appends = [
        'declareEnglishName',
        'declareChineseName',
        'SKU',
        'declareValue',
        'weight',
        'key',
    ];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class)->withTrashed();
    }

    public function delivery()
    {
        return $this->belongsTo(BulkOutboundOrderDelivery::class);
    }

    public function storageItems()
    {
        return $this->hasMany(
            BulkStorageBoxItem::class,
            'commodity_id',
            'commodity_id'
        );
    }

    public function getKeyAttribute()
    {
        return $this->commodity_id;
    }

    public function getDeclareEnglishNameAttribute()
    {
        return $this->commodity->declareEnglishName;
    }

    public function getDeclareChineseNameAttribute()
    {
        return $this->commodity->declareChineseName;
    }

    public function getDeclareValueAttribute()
    {
        return $this->commodity->declareValue;
    }

    public function getWeightAttribute()
    {
        return $this->commodity->weight;
    }

    public function getHeightAttribute()
    {
        return $this->commodity->height;
    }

    public function getWidthAttribute()
    {
        return $this->commodity->width;
    }

    public function getLengthAttribute()
    {
        return $this->commodity->length;
    }

    public function getSKUAttribute()
    {
        return $this->commodity->SKU;
    }

    public function getBarcodeAttribute()
    {
        return $this->commodity->barCode;
    }

    public function getInventoryManager()
    {
        if (!$this->inventoryManager) {
            $this->inventoryManager = new Services\Inventory\Manager\BulkOutboundOrderManager(
                $this
            );
        }
        return $this->inventoryManager;
    }
}
