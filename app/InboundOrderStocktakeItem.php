<?php

namespace App;

use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property Commodity $commodity
 */
class InboundOrderStocktakeItem extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    // old-model-name = WarehouseEntriesStocktakeItem
    // old-table-name = warehouse_entries_stocktake_item
    protected $table = 'inbound_order_stocktake_items';

    public function commodity()
    {
        return $this->belongsTo(Commodity::class)->withoutGlobalScope(DataTypeScope::class);
    }

    public function bulkCommodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id')->withoutGlobalScope(DataTypeScope::class);
    }

    /**
     * 读取到属于哪个退仓计划的箱子
     */
    public function returnBox()
    {
        return $this->belongsTo(ReturnPlanEntryBox::class, 'box_id');
    }
}
