<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;

class SmsCode extends Model
{
    use HasSnowflakePrimary;
    protected $fillable = [
        'phone',
        'code',
        'status',
        'expire_date',
        'expire_time'
    ];
}
