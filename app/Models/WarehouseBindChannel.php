<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $warehouse_id
 * @property string $channel_key
 */
class WarehouseBindChannel extends Model
{
    public static function getWarehouseBindChannelList($warehouseId)
    {
        return self::query()->where('warehouse_id', $warehouseId)->pluck('channel_key')->toArray();
    }
}
