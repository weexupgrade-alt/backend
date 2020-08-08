<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class Audit extends Model
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;

    public function getOldValuesAttribute()
    {
        return json_encode(
            json_decode($this->attributes["old_values"]),
            JSON_UNESCAPED_UNICODE
        );
    }

    public function getNewValuesAttribute()
    {
        return json_encode(
            json_decode($this->attributes["new_values"]),
            JSON_UNESCAPED_UNICODE
        );
    }
}
