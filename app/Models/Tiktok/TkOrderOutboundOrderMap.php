<?php

namespace App\Models\Tiktok;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TkOrderOutboundOrderMap
 *
 * @package App\Models\Tiktok
 * @property int    $id
 * @property int    $user_id                至美通用户 ID
 * @property int    $tk_original_order_id   tk订单 ID
 * @property int    $tk_order_id            tk订单 ID
 * @property int    $outbound_order_id      至美通出库单 ID
 * @property int    $package_id             包裹 ID
 * @property array  $order_line_item_ids    订单行项目 ID
 * @property int    $shipping_provider_id   物流提供商 ID
 * @property string $shipping_provider_name 物流提供商名称
 * @property string $state                  状态
 * @property string $order_type             订单类型
 * @property string $split_or_combine_tag   拆分或合并标签
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon $deleted_at
 */
class TkOrderOutboundOrderMap extends Pivot implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $table = 'tk_order_outbound_order_maps';

    public static array $withPivot = [
        'user_id',
        'package_id',
        'order_line_item_ids',
        'shipping_provider_id',
        'shipping_provider_name',
        'state',
        'split_or_combine_tag',
        'zipto_order_type',
        'tk_order_id',
        'tracking_number'
    ];

    public const MARK_AS_SHIPPED = 'MARK_AS_SHIPPED';
    public const MARK_AS_SHIPPED_FAILED = 'MARK_AS_SHIPPED_FAILED';
    public const FEEDBACK_SUCCESS = 'FEEDBACK_SUCCESS';
    public const FEEDBACK_FAILED = 'FEEDBACK_FAILED';

    protected $fillable = [
        'user_id',                            // 至美通用户 ID
        'tk_original_order_id',               // tk订单 ID
        'tk_order_id',                        // tk订单 ID
        'outbound_order_id',                  // 至美通出库单 ID
        'package_id',                         // 包裹 ID
        'order_line_item_ids',                // 订单行项目 ID
        'shipping_provider_id',               // 物流提供商 ID
        'shipping_provider_name',             // 物流提供商名称
        'tracking_number',                    // 物流单号
        'state',                              // 状态
        'zipto_order_type',                   // 订单类型
        'split_or_combine_tag',               // 拆分或合并标签
        'created_at',
        'updated_at',
        'deleted_at'
    ];

    protected $casts = [
        'order_line_item_ids' => 'array',
    ];

    public function getKey()
    {
        $key = parent::getKey();
        if ($this->getKeyName() == 'id' && is_null($key)) {
            /** @psalm-suppress UndefinedMagicMethod */
            return $this->where('tk_original_order_id', $this->tk_original_order_id)->where('outbound_order_id', $this->outbound_order_id)->withTrashed()->first()?->id;
        } else {
            return $key;
        }
    }
}
