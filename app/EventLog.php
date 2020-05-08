<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\EventLog
 *
 * @property int $id
 * @property int|null $actorable_id
 * @property string|null $actorable_type
 * @property int|null $targetable_id
 * @property string|null $targetable_type
 * @property string $event
 * @property array|null $meta
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $actorable
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $targetable
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\EventLog onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereActorableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereActorableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereEvent($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereTargetableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereTargetableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\EventLog whereUpdatedAt($value)
 * @method static \Illuminate\Database\Query\Builder|\App\EventLog withTrashed()
 * @method static \Illuminate\Database\Query\Builder|\App\EventLog withoutTrashed()
 * @mixin \Eloquent
 */
class EventLog extends Model
{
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
