<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class UserDiscount extends Model implements Auditable
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;
    use \OwenIt\Auditing\Auditable;

    protected $casts = [
        'discounts' => 'json',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
