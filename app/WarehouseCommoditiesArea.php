<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $warehouse_id
 * @property int $commodity_id
 * @property string $storage_area
 */
class WarehouseCommoditiesArea extends Model
{
    protected $table = 'warehouses_commodities_areas';
}
