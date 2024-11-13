<?php

namespace App\Models;

use App\BulkWarehouseEntryBox;
use App\Traits\HasSnowflakePrimary;
use App\InboundOrderStocktake;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InboundOrderStocktakeBox extends Model
{
    use SoftDeletes;
    use HasFactory;
    use HasSnowflakePrimary;

    // old-model-name = WarehouseEntriesStockTakeBox
    // old-table-name = warehouse_entries_stock_take_boxes
    protected $table = 'inbound_order_stocktake_boxes';

    protected $fillable = [
        'stocktake_id',
        'user_id',
        'box_id',
    ];

    public function box(): BelongsTo
    {
        return $this->belongsTo(BulkWarehouseEntryBox::class);
    }
}
