<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\WarehouseStorageStack
 *
 * @property string $container_id
 * @property int|null $commodity_id
 * @property int|null $count
 * @property int|null $lock_placeholder_count
 * @property string|null $lock_placeholder_release_at
 * @property string|null $release_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $warehouse_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Commodity|null $commodity
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack whereContainerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack whereLockPlaceholderCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack whereLockPlaceholderReleaseAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack whereReleaseAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageStack whereWarehouseId($value)
 * @mixin \Eloquent
 */
class WarehouseStorageStack extends WarehouseStorageArea implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public static $rawConfig = 'stack';
    protected $table = 'warehouse_storage_stacks';
    protected $primaryKey = 'container_id';
    public $incrementing = false;

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public static function putAway(
        $commodityId,
        $warehouseId,
        $count,
        $changeMethod,
        $remark = null
    ) {
        $box = self::assignBox($commodityId, $warehouseId);

        $box->addCount($count, $changeMethod, $remark);

        return [
            'container_id' => $box->container_id,
            'attempt_count' => $count,
            'fitting_count' => $count,
        ];
    }

    public static function assignBox($commodityId, $warehouseId)
    {
        $commodity = Commodity::find($commodityId);
        $stackBox = self::where('commodity_id', $commodity->id)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (is_null($stackBox)) {
            $stackBox = new self();
            $stackBox->commodity_id = $commodity->id;
            $stackBox->warehouse_id = $warehouseId;
            $stackBox->container_id = $commodity->barCode . "[{$warehouseId}]";
            $stackBox->save();
        }

        return $stackBox;
    }
}
