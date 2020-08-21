<?php

namespace App;

use Cache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Inventory\AssignWarehouse;
use DB;

class WarehouseEntry extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes, AssignWarehouse;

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
    ];

    protected $appends = [
        'total_items_count',
        'total_items_real_count',
    ];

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

    public static function selectQuery()
    {
        return DB::raw("*,
            (
                select COALESCE(SUM(count), 0) from warehouse_entry_box_items
                left join warehouse_entry_boxes on warehouse_entry_boxes.id = warehouse_entry_box_items.box_id
                where warehouse_entries.id = warehouse_entry_boxes.entry_id
            ) as total_items_count,
            (
                select COALESCE(SUM(real_count), 0) from warehouse_entry_box_items
                left join warehouse_entry_boxes on warehouse_entry_boxes.id = warehouse_entry_box_items.box_id
                where warehouse_entries.id = warehouse_entry_boxes.entry_id
            ) as total_items_real_count");
    }

    public function getTotalItemsCountAttribute()
    {
        return $this->items->sum("count");
    }

    public function getTotalItemsRealCountAttribute()
    {
        return $this->items->sum("real_count");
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
        return 'shipping';
    }

    public function allMounted()
    {
        return $this->items->reduce(function ($carry, $item) {
            $mounted = $item->mounted();
            return $carry && $mounted;
        }, true);
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.warehouse-entries.full-access",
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
                "warehouse-entries"
            );
            foreach ($this->items as $item) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $item->commodity_id,
                    Commodity::class,
                    $this->warehouse_id,
                    "warehouse-entries"
                );
            }
        }
        if (0 === strpos($entryId, 'BA')) {
            WarehouseHandleItem::createWarehouseHandleItem(
                $this->user_id,
                User::class,
                $this->warehouse_id,
                "bulk-warehouse-entries"
            );
            foreach ($this->items as $item) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $item->commodity_id,
                    BulkCommodity::class,
                    $this->warehouse_id,
                    "bulk-warehouse-entries"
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
