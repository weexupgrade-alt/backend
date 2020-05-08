<?php
/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/27
 * Time: 上午1:33
 */

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UserManagerProfit
 *
 * @property int $id
 * @property int $orderable_id
 * @property string $orderable_type
 * @property string $order_state
 * @property int $admin_user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string $order_type
 * @property string $user_id
 * @property mixed|null $price_table
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $orderable
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit whereAdminUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit whereOrderState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit whereOrderType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit whereOrderableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit whereOrderableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit wherePriceTable($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserManagerProfit whereUserId($value)
 * @mixin \Eloquent
 */
class UserManagerProfit extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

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
