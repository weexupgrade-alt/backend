<?php

namespace App\Models\Temu;

use App\OutboundOrder;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryBatchOrderList
 * @package App\Models\Temu
 * @property int $id
 * @property int $batch_id
 * @property int $outbound_order_id
 * @property array $split_order_list
 * @property OutboundOrder $outboundOder
 * @property TemuQueryBatchOrder $batchOrder
 *
 */
class TemuQueryBatchOrderList extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;

    protected $fillable = [
        'batch_id',
        'outbound_order_id',
        'split_order_list'            // 这里的 split_order_list 就是拆包后的结果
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



    public function outboundOder(): HasOne
    {
        return $this->hasOne(OutboundOrder::class, 'id', 'outbound_order_id');
    }

    public function batchOrder(): BelongsTo
    {
        return $this->belongsTo(TemuQueryBatchOrder::class, 'batch_id', 'id');
    }
}
