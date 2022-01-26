<?php

namespace App;

use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class ReturnPlanEntryBoxItem extends WarehouseEntryBoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = ['commodity_id', 'count', 'box_id', 'mounted_count'];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
    }

    public function box()
    {
        return $this->belongsTo(ReturnPlanEntryBox::class, 'box_id');
    }
}
