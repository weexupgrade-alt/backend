<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UserStatementRecord
 *
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\BulkOutboundOrder $bulkOrder
 * @property-read \App\OutboundOrder $order
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserStatementRecord newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserStatementRecord newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserStatementRecord query()
 * @mixin \Eloquent
 */
class UserStatementRecord extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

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
