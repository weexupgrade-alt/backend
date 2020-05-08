<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/9/1
 * Time: 下午1:35
 */

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UserArrearageNotice
 *
 * @property int $id
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserArrearageNotice newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserArrearageNotice newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserArrearageNotice query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserArrearageNotice whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserArrearageNotice whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserArrearageNotice whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserArrearageNotice whereUserId($value)
 * @mixin \Eloquent
 */
class UserArrearageNotice extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['user_id'];
}
