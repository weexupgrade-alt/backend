<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

class BulkWarehouseEntryBox extends WarehouseEntryBox implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    const STATE_WAIT = 'waiting_check';
    const STATE_CHECKED = 'checked';

    public function items()
    {
        return $this->hasMany(BulkWarehouseEntryBoxItem::class, 'box_id');
    }

    public function entry()
    {
        return $this->belongsTo(BulkWarehouseEntry::class, 'entry_id');
    }

    public function order()
    {
        return $this->belongsTo(BulkOutboundOrder::class, 'order_id');
    }

    public function check()
    {
        if ($this->state == static::STATE_WAIT) {
            $this->state = static::STATE_CHECKED;
            $this->save();
        }
    }

    public function holdOrder($id = null)
    {
        $this->order_id = $id;
        $this->save();
    }

    public function validateTransport($boxItems, $shouldChecked = false)
    {
        foreach ($boxItems as $item) {
            $query = BulkWarehouseEntryBoxItem::query();

            if ($shouldChecked) {
                $query = $query->whereHas('box', function ($q) {
                    $q->where('state', static::STATE_CHECKED);
                });
            }

            $item = $query->where('box_id', $this->id)
                ->where('commodity_id', $item['commodity_id'])
                ->where('mounted_count', $item['count'])
                ->first();
            if (!$item) {
                return false;
            }
        }

        return true;
    }
}
