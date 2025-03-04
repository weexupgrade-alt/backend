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

/**
 * App\DeprecatedUserManagerProfit
 *
 * @property int $id
 * @property string $orderable_type
 * @property int $orderable_id
 * @property string $order_state
 * @property int $admin_user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string $order_type
 * @property string $user_id
 * @property mixed|null $price_table
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Model|\Eloquent $orderable
 */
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
