<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class ProfitRecord extends Model implements Auditable
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['user_id', 'created_at', 'type', 'price', 'count'];
}
