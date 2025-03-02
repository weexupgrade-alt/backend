<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\WarehouseStocktakeRecommendStorageLog
 *
 * @property int $source_id
 * @property string $source_type
 * @property int $warehouse_id
 * @property int $commodity_id
 * @property int $container_id
 * @property string $storage_area
 * @property int $maxcount
 * @property int $can_count
 * @property int $user_id
 * @property int $warehouses_storages_id
 * @property int $id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
class WarehouseStocktakeRecommendStorageLog extends Model
{
    //protected $table = 'recommend_warehouses_storage';
    use SoftDeletes;

    public const SOURCE_TYPE_TRANSFER = 'commodity_transfer';

    protected $guarded = [];
}
