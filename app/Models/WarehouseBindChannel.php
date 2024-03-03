<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $warehouse_id
 * @property string $channel_key
 * @property bool $status
 */
class WarehouseBindChannel extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public const STATUS_ACTIVE = true;
    public const STATUS_INACTIVE = false;

    protected $fillable = [
        'warehouse_id',
        'channel_key',
    ];

    public static function getWarehouseBindChannelList($warehouseId)
    {
        return self::query()
            ->where([
                'warehouse_id' => $warehouseId,
                'status' => self::STATUS_ACTIVE,
            ])
            ->pluck('channel_key')
            ->toArray();
    }
}
