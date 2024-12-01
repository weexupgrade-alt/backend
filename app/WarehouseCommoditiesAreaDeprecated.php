<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $warehouse_id
 * @property int $commodity_id
 * @property string $storage_area
 * @deprecated 需要作废
 */
class WarehouseCommoditiesAreaDeprecated extends Model
{
    protected $table = 'warehouses_commodities_areas';
}
