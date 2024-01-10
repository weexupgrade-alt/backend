<?php

namespace App;

use Cache;
use Carbon\Carbon;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class UserStatement extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    public $cacheFor = 0;
    protected static $flushCacheOnUpdate = true;

    protected $fillable = ['remark', 'in', 'out'];

    protected $casts = [
        'meta' => 'array',
    ];

    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'userId',
            ],
            [
                'type' => 'text',
                'label' => 'statement_id',
                'name' => 'statementId',
                'validations' => [
                    'isAlphanumeric' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => 'orderId',
                'name' => 'order_id',
                'validations' => [
                    'isAlphanumeric' => true
                ]
            ],
            [
                'type' => 'select',
                'label' => 'type',
                'name' => 'direction',
                'options' => [
                    [
                        'label' => '入账',
                        'value' => 'in',
                    ],
                    [
                        'label' => '出账',
                        'value' => 'out',
                    ],
                ],
            ],
            self::currencyFilter(),
            self::filterDate(),
        ];
    }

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
        return $this->belongsTo(BulkOutboundOrder::class, 'order_id', 'orderId');
    }

    public function entry()
    {
        return $this->belongsTo(WarehouseEntry::class, 'order_id', 'entryId');
    }

    public function bulkEntry()
    {
        return $this->belongsTo(BulkWarehouseEntry::class, 'order_id', 'entryId');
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

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            'admin.user-statements.full-access',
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
    }

    public static function getLastByUser($user_id)
    {
        return self::where('user_id', $user_id)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->first();
    }
}
