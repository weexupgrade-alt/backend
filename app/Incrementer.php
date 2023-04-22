<?php

namespace App;

use DB;

class Incrementer
{
    public static function nextVal($namespace)
    {
        DB::statement("create sequence if not exists {$namespace}");
        return  DB::select("select nextval('{$namespace}')")[0]->nextval;
    }
}
