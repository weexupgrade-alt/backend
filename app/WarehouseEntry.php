<?php

namespace App;

use Cache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use App\Traits\StateMachine;
use App\Services\Inventory\AssignWarehouse;
use LogicException;
use DB;

class WarehouseEntry extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;
    use AssignWarehouse;

    const STATE_DRAFT = 'draft';
    const STATE_CONFIRMED = 'confirmed';
    const STATE_SHIPPING = 'shipping';
    const STATE_RESERVED = 'reserved';
    const STATE_ON_SHELVES = 'on_shelves';

    const TYPE_EXPRESS = 'express'; // 快递
    const TYPE_PARTLY = 'partly'; // 散卡
    const TYPE_FULL = 'full'; // 整柜

    const CHARGE_COUNTING = 'charge_counting';
    const CHARGE_UNLOADING = 'charge_unloading';

    const CHARGE_UNLOADING_OFFICIAL_FULL = 'unloading_official_full';
    const CHARGE_UNLOADING_OFFICIAL_PARTLY = 'unloading_official_partly';
    const CHARGE_UNLOADING_THIRDPARTY_FULL = 'unloading_thirdparty_full';
    const CHARGE_UNLOADING_THIRDPARTY_PARTLY = 'unloading_thirdparty_partly';
    const CHARGE_UNLOADING_THIRDPARTY_EXPRESS = 'unloading_thirdparty_express';

    protected $chargeManager = null;
    protected $chargeType = null;

    protected $fillable = [
        'trackingNumber',
        'delivery',
        'selfDelivery',
        'remark',
        'sender',
        'address',
        'zipCode',
        'contact',
        'boxes_count',
        'warehouse_id',
        'user_id',
        'commercial_invoice_url',
        'packing_list_url',
        'customs_file_url',
        'entry_type', // 头程类型
        'is_official_shipper', // 是否至美通自营
        'has_live_unloading_charge', // 是否有当场卸柜费
        'box_standard', // 箱子规格
    ];

    protected $appends = [
        'total_items_count',
        'total_items_real_count',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_DRAFT, // 草稿
            static::STATE_CONFIRMED, // 已确认
            static::STATE_SHIPPING, // 在途
            static::STATE_RESERVED, // 已预约
            static::STATE_ON_SHELVES, // 已上架
        ];

        $defaultState = static::STATE_DRAFT;

        $events = [
            [
                'name' => 'confirm',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_CONFIRMED,
                'before' => function () {
                },
                'after' => function () {
                },
            ],
            [
                'name' => 'confirm_shipping',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_SHIPPING,
            ],
            [
                'name' => 'approved',
                'from' => static::STATE_CONFIRMED,
                'to' => static::STATE_SHIPPING,
            ],
            [
                'name' => 'approve_failed',
                'from' => static::STATE_CONFIRMED,
                'to' => static::STATE_DRAFT,
            ],
            [
                'name' => 'reserved',
                'from' => static::STATE_SHIPPING,
                'to' => static::STATE_RESERVED,
            ],
            [
                'name' => 'finished',
                'from' => static::STATE_RESERVED,
                'to' => static::STATE_ON_SHELVES,
                'after' => function () {
                    MessageHelper::createEntryReceivedMessages($this->user_id, $this->entryId);
                },
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function boxes()
    {
        return $this->hasMany(WarehouseEntryBox::class, 'entry_id');
    }

    public function items()
    {
        return $this->hasManyThrough(WarehouseEntryBoxItem::class, WarehouseEntryBox::class, 'entry_id', 'box_id');
    }

    public function orders()
    {
        return $this->hasMany(OutboundOrder::class, 'entry_id');
    }

    public function getTotalItemsCountAttribute()
    {
        return $this->items->sum('count');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function getTotalItemsRealCountAttribute()
    {
        return $this->items->sum('real_count');
    }

    public static function calcEntryId($user_id)
    {
        $today = date('ymd');
        $key = $user_id . $today . 'warehouseentry';

        $entryId = 1;

        if (Cache::has($key)) {
            $oldEntryId = Cache::get($key);
            $entryId = intval($oldEntryId) + 1;
        }

        $entryId = str_pad($entryId, 4, '0', STR_PAD_LEFT);

        $expiresAt = Carbon::now()->addDays(2);

        Cache::put($key, $entryId, $expiresAt);

        return static::orderIdPrefix() . $user_id . $today . $entryId;
    }

    protected static function orderIdPrefix()
    {
        return 'A';
    }

    public static function initState()
    {
        return static::STATE_DRAFT;
    }

    public static function supportEntryType($isOfficial, $entryType)
    {
        $types = [
            static::TYPE_PARTLY,
            static::TYPE_FULL,
        ];

        if (!$isOfficial) {
            $types[] = static::TYPE_EXPRESS;
        }

        return in_array($entryType, $types);
    }

    public function allMounted()
    {
        return $this->items->reduce(function ($carry, $item) {
            $mounted = $item->mounted();

            return $carry && $mounted;
        }, true);
    }

    public function setChargeType($type)
    {
        if (!in_array($type, [static::CHARGE_COUNTING, static::CHARGE_UNLOADING])) {
            throw new LogicException('不支持扣费的头程类型');
        }

        if ($type == static::CHARGE_UNLOADING) {
            $official = $this->is_official_shipper ? 'official' : 'thirdparty';
            $entryType = $this->entry_type;

            if (!static::supportEntryType($this->is_official_shipper, $this->entry_type)) {
                throw new LogicException('不支持扣费的头程类型1');
            }

            $type = "unloading_{$official}_{$entryType}";
        }

        $this->chargeType = $type;
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $type = $this->chargeType;
            $this->chargeManager = $this->chargeItemsMap()[$type];
        }

        return $this->chargeManager;
    }

    protected function chargeItemsMap()
    {
        return [
            static::CHARGE_UNLOADING_OFFICIAL_FULL => new Services\Charge\Manager\WarehouseEntry\Official\UnloadingFullManager($this),
        ];
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->entryId;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            'admin.warehouse-entries.full-access',
            $currentWarehouse
        );
    }

    public function performWarehouseHandleItems()
    {
        $entryId = $this->entryId;

        if (0 === strpos($entryId, 'A')) {
            WarehouseHandleItem::createWarehouseHandleItem(
                $this->user_id,
                User::class,
                $this->warehouse_id,
                'warehouse-entries'
            );
            foreach ($this->items as $item) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $item->commodity_id,
                    Commodity::class,
                    $this->warehouse_id,
                    'warehouse-entries'
                );
            }
        }
        if (0 === strpos($entryId, 'BA')) {
            WarehouseHandleItem::createWarehouseHandleItem(
                $this->user_id,
                User::class,
                $this->warehouse_id,
                'bulk-warehouse-entries'
            );
            foreach ($this->items as $item) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $item->commodity_id,
                    BulkCommodity::class,
                    $this->warehouse_id,
                    'bulk-warehouse-entries'
                );
            }
        }
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        self::creating(function ($model) {
            $model->entryId = self::calcEntryId($model->user_id);
            $model->state = self::initState();
        });

        self::created(function ($model) {
            $entryId = $model->entryId;
            if (0 === strpos($entryId, 'RP')) {
                //退仓计划不处理
            } else {
                // 创建完头程之后给管理员发消息
                MessageHelper::notifyEntryCreated($model);
            }
            $model->performWarehouseHandleItems();
        });

        self::updated(function ($model) {
            $model->performWarehouseHandleItems();
        });
    }
}
