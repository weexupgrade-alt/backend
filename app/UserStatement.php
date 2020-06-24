<?php

namespace App;

use Cache;
use Carbon\Carbon;
use OwenIt\Auditing\Contracts\Auditable;

class UserStatement extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['remark', 'in', 'out'];

    protected $casts = [
        'meta' => 'array',
    ];

    public static function calcstatementId($user_id)
    {
        $today = date('ymd');
        $key = $user_id . $today . 'statement';

        $entryId = 1;

        if (Cache::has($key)) {
            $oldEntryId = Cache::get($key);
            $entryId = intval($oldEntryId) + 1;
        }

        $entryId = str_pad($entryId, 4, '0', STR_PAD_LEFT);

        $expiresAt = Carbon::now()->addDays(2);

        Cache::put($key, $entryId, $expiresAt);

        return 'W' . $user_id . $today . $entryId;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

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

    public function getDetailPrice($item)
    {
        if (isset($this->meta['items'])) {
            foreach ($this->meta['items'] as $priceItem) {
                if ($priceItem['name'] == $item) {
                    if ($priceItem['price']) {
                        return $priceItem['price'];
                    }
                }
            }
        }

        return 0;
    }

    public function getUpsServiceCharge()
    {
        $fee = 0;
        if ($this->bulkOrder) {
            foreach ($this->bulkOrder->deliveries as $key => $item) {
                if (
                    $item->shipping_channel_key == 'ups' &&
                    $this->bulkOrder->auto_label == 1
                ) {
                    foreach ($item->boxes as $box) {
                        $fee += $box->base_shipping_charge;
                    }
                }
            }
        }

        return number_format($fee * 0.15, 2);
    }

    public function toProfitRecord()
    {
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.user-statements.full-access",
            $currentWarehouse
        );
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        self::creating(function ($model) {
            $model->statementId = self::calcstatementId($model->user_id);
        });

        self::created(function (UserStatement $model) {
            $model->toProfitRecord();
        });
    }
}
