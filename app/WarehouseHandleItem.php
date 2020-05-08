<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\WarehouseHandleItem
 *
 * @property int $id
 * @property string $handleable_type
 * @property int $handleable_id
 * @property int $warehouse_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $permission
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $handleable
 * @property-read \App\Warehouse $warehouse
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem whereHandleableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem whereHandleableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem wherePermission($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseHandleItem whereWarehouseId($value)
 * @mixin \Eloquent
 */
class WarehouseHandleItem extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    private $inventoryManager = null;

    protected $fillable = [
        'handleable_id',
        'handleable_type',
        'warehouse_id',
        'permission',
    ];

    public function handleable()
    {
        return $this->morphTo();
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public static function createWarehouseHandleItem(
        $handleableId,
        $handleableType,
        $warehouseId,
        $permission
    ) {
        if ($handleableType == User::class) {
            $d = '.users-access';
        } elseif ($handleableType == Commodity::class) {
            $d = '.commodities-access';
        } elseif ($handleableType == BulkCommodity::class) {
            $d = '.bulk-commodities-access';
        } else {
            throw new LogicException("Unknown  warehouse handle item.");
        }

        self::updateOrCreate(
            [
                'handleable_id' => $handleableId,
                'handleable_type' => $handleableType,
            ],
            [
                'handleable_id' => $handleableId,
                'handleable_type' => $handleableType,
                'warehouse_id' => $warehouseId,
                'permission' => 'admin.' . $permission . $d,
            ]
        );
    }
}
