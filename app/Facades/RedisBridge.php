<?php

namespace App\Facades;

use Illuminate\Support\Facades\Facade;

class RedisBridge extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'RedisBridge';
    }
}
