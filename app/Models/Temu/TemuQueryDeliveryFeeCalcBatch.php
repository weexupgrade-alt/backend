<?php

namespace App\Models\Temu;

use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryOrder
 * @package App\Models\Temu
 * @property int $user_id
 * @property int $calc_id
 * @property string $batch_group_id
 * @property string $cw_warehouse_code
 * @property string $logistics_product_code
 * @property array $order_list
 * @property array $calc_result
 */
class TemuQueryDeliveryFeeCalcBatch extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    protected $fillable = [
        'user_id',
        'calc_id',
        'batch_id',
        'batch_group_id',
        'cw_warehouse_code',
        'logistics_product_code',
        'order_list',
    ];

    protected $casts = [
        'order_list' => 'array',
        'calc_result' => 'array',
    ];

    public function feeCalc(): BelongsTo
    {
        return $this->belongsTo(TemuQueryDeliveryFeeCalc::class, 'calc_id', 'id');
    }
}
