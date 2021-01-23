<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

class BulkWarehouseEntryBoxItem extends WarehouseEntryBoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $appends = [
        'is_in_order'
    ];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
    }

    public function box()
    {
        return $this->belongsTo(BulkWarehouseEntryBox::class, 'box_id');
    }

    public function getIsInOrderAttribute()
    {
        return !!$this->box->order;
    }

    public function check($count)
    {
        $this->mounted_count += $count;
        $this->save();

        $this->box->check();
    }
}
