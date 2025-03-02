<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/5/14
 * Time: 下午6:12.
 */

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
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
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\User $user
 */
class WxUser extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = ['user_id', 'openid', 'avatar', 'nickname'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
