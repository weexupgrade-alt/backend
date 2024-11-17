<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;

/**
 * @property int $item_id
 * @property string $new_barcode
 * @property int $count
 * @property string $new_barcode_image_url
 */
class BulkOutboundOrderDeliveryItemNewBarcode extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use HasSnowflakePrimary;
    use Auditable;

    protected $fillable = [
        'item_id',
        'new_barcode',
        'count',
        'new_barcode_image_url'
    ];
}
