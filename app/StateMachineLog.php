<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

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
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read Model|\Eloquent $logable
 */
class StateMachineLog extends Model
{
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = ['from', 'to', 'event'];

    public function logable()
    {
        return $this->morphTo();
    }
}
