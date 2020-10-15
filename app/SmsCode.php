<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class SmsCode extends Model
{
    protected $fillable = [
        'phone',
        'code',
        'status',
        'expire_date',
        'expire_time'
    ];
}
