<?php

namespace App;

use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property \Illuminate\Database\Eloquent\Collection|\App\InboundOrderBoxItem[]|null $items
 * @property \App\InboundOrder $entry
 * @package App
 */
class InboundOrderBox extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    public const STATE_WAIT = 'waiting_check'; // 初始状态：未上架、未清点
    public const STATE_STOCKTAKE = 'stock_take'; // 已清点
    public const STATE_CHECKED = 'checked'; // 已上架
    public const STATE_DISABLED = 'disabled';

    protected $fillable = ['boxId'];

    //protected $table = 'v2_warehouse_entry_boxes';

    public static function boot()
    {
        parent::boot();

        self::updating(function (InboundOrderBox $model) {
            if ($model->getOriginal('state') === self::STATE_DISABLED) { //弃用的箱子一般不给update
                if (
                    !is_null($model->getOriginal('order_id'))
                    && is_null($model->order_id)
                    && $model->state === self::STATE_DISABLED
                ) {
                    //如果是把箱子去除发货订单绑定，并且保留弃用状态，那么就不阻止。
                } else {
                    throw new LogicException('The entry box is disabled. ID:' . $model->id);
                }
            }
        });
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        $uuidRequestUuidKey = 'app.audit_tags_requests';
        $tagsRequests = config($uuidRequestUuidKey);
        if (!$tagsRequests) {
            config([$uuidRequestUuidKey => [
                'uuid' => \Illuminate\Support\Str::uuid(),
            ]]);
            $tagsRequests = config($uuidRequestUuidKey);
        }
        $tagsRequests = array_merge($tagsRequests, [
            'user_name' => Auth::user() ? (Auth::user()->username ?? Auth::user()->name) : '',
            'role_name' => Auth::user()?->role?->name,
        ]);
        // ASN编码, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->entry->entryId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }


    public function items()
    {
        return $this->hasMany(InboundOrderBoxItem::class, 'box_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function entry()
    {
        return $this->belongsTo(InboundOrder::class, 'entry_id');
    }

    public function order()
    {
        return $this->belongsTo(OutboundOrder::class, 'order_id');
    }

    public function check()
    {
        if (in_array($this->state, [static::STATE_WAIT, static::STATE_STOCKTAKE])) {
            $this->state = static::STATE_CHECKED;
            $this->save();
        }
    }


    public function holdOrder($id = null)
    {
        $this->order_id = $id;
        $this->save();
    }

    public function validateTransport($boxItems, $shouldChecked = false)
    {
        foreach ($boxItems as $item) {
            $query = InboundOrderBoxItem::query();

            if ($shouldChecked) {
                $query = $query->whereHas('box', function ($q) {
                    $q->where('state', static::STATE_CHECKED);
                });
            }

            $item = $query->where('box_id', $this->id)
                ->where('commodity_id', $item['commodity_id'])
                ->where('mounted_count', $item['count'])
                ->first();
            if (!$item) {
                return false;
            }
        }

        return true;
    }

    public function disable()
    {
        if ($this->state !== self::STATE_CHECKED) {
            throw new LogicException('Only checked box can be disabled. ID=' . $this->id);
        }
        $this->state = self::STATE_DISABLED;
        $this->save();
    }
}
