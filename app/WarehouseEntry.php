<?php

namespace App;

use Cache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Inventory\AssignWarehouse;

/**
 * App\WarehouseEntry
 *
 * @property int $id
 * @property string $entryId
 * @property string|null $trackingNumber
 * @property bool $selfDelivery
 * @property float $weight
 * @property string|null $delivery
 * @property string|null $state
 * @property string|null $sender
 * @property string|null $address
 * @property string|null $zipCode
 * @property string|null $contact
 * @property string|null $remark
 * @property string|null $questionRemark
 * @property int $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $deleted_at
 * @property-read int|null $boxes_count
 * @property int $warehouse_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseEntryBox[] $boxes
 * @property-read mixed $total_items_count
 * @property-read mixed $total_items_real_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseEntryBoxItem[] $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrder[] $orders
 * @property-read int|null $orders_count
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\WarehouseEntry onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereBoxesCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereContact($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereDelivery($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereQuestionRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereSelfDelivery($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereSender($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereTrackingNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereWarehouseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntry whereZipCode($value)
 * @method static \Illuminate\Database\Query\Builder|\App\WarehouseEntry withTrashed()
 * @method static \Illuminate\Database\Query\Builder|\App\WarehouseEntry withoutTrashed()
 * @mixin \Eloquent
 */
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

    public function boxes()
    {
        return $this->hasMany(WarehouseEntryBox::class, 'entry_id');
    }

    public function items()
    {
        return $this->hasManyThrough(
            WarehouseEntryBoxItem::class,
            WarehouseEntryBox::class,
            'entry_id',
            'box_id'
        );
    }

    public function orders()
    {
        return $this->hasMany(OutboundOrder::class, 'entry_id');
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

            if (0 === strpos($entryId, 'A')) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $model->user_id,
                    User::class,
                    $model->warehouse_id,
                    "warehouse-entries"
                );
                foreach ($model->items as $item) {
                    WarehouseHandleItem::createWarehouseHandleItem(
                        $item->commodity_id,
                        Commodity::class,
                        $model->warehouse_id,
                        "warehouse-entries"
                    );
                }
            }
            if (0 === strpos($entryId, 'BA')) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $model->user_id,
                    User::class,
                    $model->warehouse_id,
                    "bulk-warehouse-entries"
                );
                foreach ($model->items as $item) {
                    WarehouseHandleItem::createWarehouseHandleItem(
                        $item->commodity_id,
                        BulkCommodity::class,
                        $model->warehouse_id,
                        "bulk-warehouse-entries"
                    );
                }
            }
        });
    }
}
