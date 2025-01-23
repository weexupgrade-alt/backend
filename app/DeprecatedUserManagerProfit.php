<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/27
 * Time: 上午1:33
 */

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class DeprecatedUserManagerProfit extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = [
        'price_table',
        'order_type',
        'order_state',
        'admin_user_id',
        'user_id',
    ];

    public function orderable()
    {
        return $this->morphTo();
    }
}
