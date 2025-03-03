<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\InboundOrderWarehouseStorageBoxMap
 *
 * @property int $id
 * @property int $bulk_storage_box_id
 * @property int $bulk_warehouse_entry_box_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\InboundOrderBox|null $entryBox
 * @property-read \App\WarehouseStorageBox|null $storageBox
 */
class InboundOrderWarehouseStorageBoxMap extends Model implements Auditable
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
        return $this->belongsTo(WarehouseStorageBox::class, 'bulk_storage_box_id', 'id');
    }

    public function entryBox()
    {
        return $this->belongsTo(InboundOrderBox::class, 'bulk_warehouse_entry_box_id', 'id');
    }
}
