<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class SmsCode extends Model
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;
    protected $fillable = ['phone', 'code', 'status', 'expire_date'];
}
