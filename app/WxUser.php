<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/5/14
 * Time: 下午6:12
 */

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\WxUser
 *
 * @property int $id
 * @property string $openid
 * @property int $user_id
 * @property int $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $nickname
 * @property string|null $avatar
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser whereAvatar($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser whereNickname($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser whereOpenid($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WxUser whereUserId($value)
 * @mixin \Eloquent
 */
class WxUser extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['user_id', 'openid', 'avatar', 'nickname'];
}
