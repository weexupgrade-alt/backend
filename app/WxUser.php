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

class WxUser extends Model implements Auditable
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['user_id', 'openid', 'avatar', 'nickname'];
}
