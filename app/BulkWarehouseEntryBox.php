<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

class BulkWarehouseEntryBox extends WarehouseEntryBox implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public function items()
    {
        return $this->hasMany(BulkWarehouseEntryBoxItem::class, 'box_id');
    }

    public function entry()
    {
        return $this->belongsTo(BulkWarehouseEntry::class, 'entry_id');
    }
}
