<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $event
 * @property array $meta
 */
class EventLog extends Model
{
    use HasSnowflakePrimary;

    use SoftDeletes;

    /**
     * 应该被调整为日期的属性
     *
     * @var array
     */
    protected $dates = ['deleted_at'];

    protected $casts = [
        'meta' => 'array',
    ];

    public function actorable()
    {
        return $this->morphTo();
    }

    public function targetable()
    {
        return $this->morphTo();
    }

    public static function build($event, $actor, $target, $params = [])
    {
        $log = new EventLog();
        $log->event = $event;

        if (isset($actor)) {
            $log->actorable()->associate($actor);
        }

        if (isset($target)) {
            $log->targetable()->associate($target);
        }

        $log->meta = $params;

        $log->save();
    }
}
