<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class StateMachineLog extends Model
{

    protected $fillable = ['from', 'to', 'event'];

    public function logable()
    {
        return $this->morphTo();
    }
}
