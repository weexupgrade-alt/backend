<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property \App\BulkCommodity $commodity
 */
class ReturnPlanEntryBoxItem extends WarehouseEntryBoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = ['commodity_id', 'count', 'box_id', 'mounted_count'];

    protected $appends = [
        'SKU',
        'barCode',
    ];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
    }

    public function box()
    {
        return $this->belongsTo(ReturnPlanEntryBox::class, 'box_id');
    }

    public function getSKUAttribute()
    {
        return $this->commodity->SKU;
    }

    public function getBarCodeAttribute()
    {
        return $this->commodity->barCode;
    }
}
