<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/5/14
 * Time: 下午6:12.
 */

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class WxUser extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = ['user_id', 'openid', 'avatar', 'nickname'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
