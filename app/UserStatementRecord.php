<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

class UserStatementRecord extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public $cacheFor = 0;
    protected static $flushCacheOnUpdate = true;

    protected $fillable = [
        'statementId',
        'beforeAmount',
        'afterAmount',
        'in',
        'out',
        'remark',
        'user_id',
        'order_id',
        'tracking_no',
        'basic_shipping_amount',
        'fuel_charge',
        'processing_charge',
        'packing_charge',
        'contact_name',
        'state',
        'city',
        'postal_code',
        'street1',
        'street2',
        'phone',
        'weight',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function order()
    {
        return $this->belongsTo(OutboundOrder::class, 'order_id', 'orderId');
    }

    public function bulkOrder()
    {
        return $this->belongsTo(
            BulkOutboundOrder::class,
            'order_id',
            'orderId'
        );
    }
}
