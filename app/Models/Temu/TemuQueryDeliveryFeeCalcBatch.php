<?php

namespace App\Models\Temu;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryOrder
 *
 * @package App\Models\Temu
 * @property int $user_id
 * @property int $calc_id
 * @property string $batch_group_id
 * @property string $cw_warehouse_code
 * @property string $logistics_product_code
 * @property array $order_list
 * @property array $price_list
 * @property bool $can_delivery default true
 * @property string $can_not_delivery_reason
 * @property int $id
 * @property string $batch_id 订单号
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Models\Temu\TemuQueryDeliveryFeeCalc|null $feeCalc
 */
class TemuQueryDeliveryFeeCalcBatch extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'calc_id',
        'batch_id',
        'batch_group_id',
        'cw_warehouse_code',
        'logistics_product_code',
        'order_list',
        'price_list',
        'can_delivery',
        'can_not_delivery_reason'
    ];

    protected $casts = [
        'order_list' => 'array',
        'price_list' => 'array',
    ];

    public function feeCalc(): BelongsTo
    {
        return $this->belongsTo(TemuQueryDeliveryFeeCalc::class, 'calc_id', 'id');
    }
}
