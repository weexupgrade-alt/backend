<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BulkStorageBoxMap extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'bulk_storage_box_id',
        'bulk_warehouse_entry_box_id',
    ];

    public function storageBox()
    {
        return $this->belongsTo(BulkStorageBox::class, 'bulk_storage_box_id', 'id');
    }

    public function entryBox()
    {
        return $this->belongsTo(BulkWarehouseEntryBox::class, 'bulk_warehouse_entry_box_id', 'id');
    }
}
