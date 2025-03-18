<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;

/**
 * App\ModelLog
 *
 * @deprecated 随后面清理出入库日志相关类时，一起删除掉
 * @property-read mixed $after_quantity
 * @property-read mixed $before_quantity
 * @property-read mixed $type
 * @property-read Model|\Eloquent $logable
 */
class ModelLog extends Model
{
    use HasSnowflakePrimary;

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

        foreach ($params as $key => $val) {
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

    public function getBeforeQuantityAttribute()
    {
        if ($this->attributes['before_quantity'] == 0 && $this->attributes['after_quantity'] == 0) {
            return 'N/A';
        }
        return $this->attributes['before_quantity'];
    }

    public function getAfterQuantityAttribute()
    {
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
