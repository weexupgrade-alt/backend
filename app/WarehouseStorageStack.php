<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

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
        $commodity = Commodity::query()->withoutGlobalScope(
            \App\Scopes\DataAccessScope::class
        )->find($commodityId);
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
