<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use App\Exceptions\LogicException;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseHandleItem extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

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

    public static function ownUsers($currentWarehouse)
    {
        $userIDs = [];

        $users = self::where('warehouse_id', $currentWarehouse->id)
            ->where('handleable_type', User::class)
            ->get();

        if ($users) {
            $userIDs = $users->pluck("handleable_id")->unique()->all();
        }

        return $userIDs;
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
                'warehouse_id' => $warehouseId,
                'permission' => 'admin.' . $permission . $d,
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
