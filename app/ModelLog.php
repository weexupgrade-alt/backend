<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class ModelLog extends Model
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;

    protected $casts = [
        'meta' => 'array',
    ];

    public function logable()
    {
        return $this->morphTo();
    }

    public static function build($event, $meta, $warehouseId)
    {
        $log = new self();
        $log->event = $event;
        $log->meta = $meta;
        $log->warehouse_id = $warehouseId;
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
}
