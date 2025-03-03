<?php

namespace App\Models;

use App\InboundOrderBox;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\InboundOrderStocktakeBox
 *
 * @property int $id
 * @property int|null $stocktake_id
 * @property int|null $user_id
 * @property int|null $box_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read InboundOrderBox|null $box
 */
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
        return $this->belongsTo(InboundOrderBox::class);
    }
}
