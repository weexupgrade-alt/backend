<?php

namespace App\Models\Temu;

use App\BulkOutboundOrder;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryBulkBatchOrderList
 * @package App\Models\Temu
 * @property int $id
 * @property int $bulk_batch_id
 * @property int $bulk_outbound_order_id
 * @property array $split_order_list
 * @property BulkOutboundOrder $bulkOutboundOder
 * @property TemuQueryBulkBatchOrder $bulkBatchOrder
 */
class TemuQueryBulkBatchOrderList extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;

    protected $fillable = [
        'bulk_batch_id',
        'bulk_outbound_order_id',
        'split_order_list'            // 大宗不会拆包
    ];


    /*
    [
        {
        "cwSkuCode": "auto_sku_001",
        "orderSn": "o00002",
        "qty": 2
        }
    ]*/
    protected $casts = [
        'order_list' => 'array',
    ];



    public function bulkOutboundOder(): HasOne
    {
        return $this->hasOne(BulkOutboundOrder::class, 'id', 'bulk_outbound_order_id');
    }

    public function bulkBatchOrder(): BelongsTo
    {
        return $this->belongsTo(TemuQueryBulkBatchOrder::class, 'bulk_batch_id', 'id');
    }
}
