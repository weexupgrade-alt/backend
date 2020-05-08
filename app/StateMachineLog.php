<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * App\StateMachineLog
 *
 * @property int $id
 * @property string $from
 * @property string $to
 * @property int $logable_id
 * @property string $logable_type
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $event
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $logable
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog whereEvent($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog whereFrom($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog whereLogableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog whereLogableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog whereTo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StateMachineLog whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class StateMachineLog extends Model
{
    protected $fillable = ['from', 'to', 'event'];

    public function logable()
    {
        return $this->morphTo();
    }
}
