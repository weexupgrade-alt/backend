<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;

class StateMachineLog extends Model
{
    use HasSnowflakePrimary;
    protected $fillable = ['from', 'to', 'event'];

    public function logable()
    {
        return $this->morphTo();
    }
}
