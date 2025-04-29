<?php

namespace App;

use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\DataScopePermission
 *
 * @property int $id
 * @property string $handleable_type
 * @property int $handleable_id
 * @property int $warehouse_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $permission
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Model|\Eloquent $handleable
 * @property-read \App\Warehouse|null $warehouse
 */
class DataScopePermission extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use SoftDeletes;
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
        } else {
            throw new LogicException(Helper::trans('data-scope-permission.create-warehouse-handle-item.unknown-warehouse-handle-item'));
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
