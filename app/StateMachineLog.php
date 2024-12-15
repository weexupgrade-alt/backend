<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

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
