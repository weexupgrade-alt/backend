<?php

namespace App\Models;

use App\Helper;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;

/**
 * @property int $item_id
 * @property string $new_barcode
 * @property int $count
 * @property string $new_barcode_image_url
 */
class OutboundOrderDeliveryItemNewBarcode extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use HasSnowflakePrimary;
    use Auditable;
    use SoftDeletes;

    protected $table = 'outbound_order_item_new_barcodes';
    protected $fillable = [
        'item_id',
        'new_barcode',
        'count',
        'new_barcode_image_url'
    ];

    public function setNewBarcodeImageUrlAttribute($newBarcodeImageUrlAttribute): void
    {
        $this->attributes['new_barcode_image_url'] = Helper::ossPath($newBarcodeImageUrlAttribute);
    }

    public function getNewBarcodeImageUrlAttribute($newBarcodeImageUrlAttribute): ?string
    {
        return Helper::ossUrl($newBarcodeImageUrlAttribute);
    }
}
