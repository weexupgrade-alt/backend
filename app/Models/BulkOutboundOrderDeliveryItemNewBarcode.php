<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;

class BulkOutboundOrderDeliveryItemNewBarcode extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use HasSnowflakePrimary;
    use Auditable;

    protected $fillable = [
        'item_id',
        'new_barcode',
        'count',
    ];
}
