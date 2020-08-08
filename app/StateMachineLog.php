<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class StateMachineLog extends Model
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;
    protected $fillable = ['from', 'to', 'event'];

    public function logable()
    {
        return $this->morphTo();
    }
}
