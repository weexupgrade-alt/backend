<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class BulkOutboundOrderDeliveryBoxItem
 *
 * @package App
 * @property int $id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \App\Commodity $commodity
 * @method \App\OutboundOrderDeliveryBoxItem items()
 * @property OutboundOrderDeliveryBox $box
 * @property int $commodity_id
 * @property int $box_id
 * @property int $count
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $s_k_u
 */
class OutboundOrderDeliveryBoxItem extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = ['commodity_id', 'box_id', 'count'];

    protected $table = 'outbound_order_box_items';

    protected $appends = [];

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->box?->order?->orderId, /** @phpstan-ignore-line */
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function commodity()
    {
        return $this->belongsTo(
            Commodity::class,
            'commodity_id'
        )->withTrashed();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function box()
    {
        return $this->belongsTo(OutboundOrderDeliveryBox::class, 'box_id');
    }

    public function getSKUAttribute()
    {
        return $this->commodity->SKU;
    }

    public function orderItem()
    {
        return $this->box->order
            ->items()
            ->where('commodity_id', $this->commodity_id)
            ->first();
    }
}
