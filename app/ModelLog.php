<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * App\ModelLog
 *
 * @property int $id
 * @property string $logable_id
 * @property string $logable_type
 * @property string $event
 * @property array|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $warehouse_id
 * @property-read mixed $type
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $logable
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog whereEvent($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog whereLogableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog whereLogableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ModelLog whereWarehouseId($value)
 * @mixin \Eloquent
 */
class ModelLog extends Model
{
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
