<?php

namespace App;

use App\Observers\UserDisableObserver;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BulkWarehouseInventoryLog extends ModelLog implements Auditable
{

    protected $table = 'bulk_warehouse_inventory_logs';

    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;

    protected $casts = [
        'meta' => 'array',
    ];

    public function logable()
    {
        return $this->morphTo();
    }

    public static function build($params)
    {
        $log = new self();

        foreach($params AS $key => $val) {
            $log->$key = $val;
        }
        return $log;
    }

    public function getTypeAttribute()
    {
        if (!isset($this->attributes['type'])) {
            return null;
        }

        if (in_array($this->attributes['type'], ['fba', 'vc', 've'])) {
            return strtoupper($this->attributes['type']);
        }

        if ($this->attributes['type'] == 'wayfair') {
            return 'Wayfair';
        }
        return $this->attributes['type'];
    }

    public function getBeforeQuantityAttribute() {
        if ($this->attributes['before_quantity'] == 0 && $this->attributes['after_quantity'] == 0) {
            return 'N/A';
        }
        return $this->attributes['before_quantity'];
    }

    public function getAfterQuantityAttribute() {
        if ($this->attributes['before_quantity'] == 0 && $this->attributes['after_quantity'] == 0) {
            return 'N/A';
        }
        return $this->attributes['after_quantity'];
    }

    public static function boot()
    {
        parent::boot();
        self::observe(UserDisableObserver::class);
    }

}
