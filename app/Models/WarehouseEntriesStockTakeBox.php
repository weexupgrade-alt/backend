<?php

namespace App\Models;

use App\BulkWarehouseEntryBox;
use App\Traits\HasSnowflakePrimary;
use App\WarehouseEntriesStocktake;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class WarehouseEntriesStockTakeBox extends Model
{
    use SoftDeletes;
    use HasFactory;
    use HasSnowflakePrimary;

    protected $fillable = [
        'stocktake_id',
        'user_id',
        'box_id',
    ];

    public function box(): BelongsTo
    {
        return $this->belongsTo(BulkWarehouseEntryBox::class);
    }

    public function stockTake()
    {
        return $this->belongsTo(WarehouseEntriesStocktake::class);
    }
}
