<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class WarehousesStorageCommoditiesBacklog extends Model implements Auditable
{
    use SoftDeletes;
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = [
        'status',
        'source',
        'source_id',
        'container_id',
        'commodity_id',
        'warehouse_id',
        'batch_id',
        'count',
        'is_location_last_storage',
        'put_on_at',
        'serial_number',
        'warehouses_storages_id',
    ];

    protected $casts = [
        'put_on_at' => 'datetime',
    ];


    public const STATUS_DRAFT = 'draft';
    public const STATUS_CANCEL = 'cancel';
    public const STATUS_CONFIRM = 'confirm';

    public const SOURCE_ORDER = 'outbound';

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function container()
    {
        return $this->belongsTo(WarehousesStorage::class, 'warehouses_storages_id');
    }

    public function batch()
    {
        return $this->belongsTo(WarehousesStorageCommodity::class, 'batch_id');
    }

    public static function boot()
    {
        parent::boot();

        /**
         * @wuhuaji_notice 创建时似乎不会触发，待查
         */
        self::updated(function (self $model) {
            $model->container->updateLockCount();
        });
    }
}
