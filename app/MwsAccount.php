<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/3/6
 * Time: 上午7:18
 */

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class MwsAccount extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = [
        'aws_access_key_id',
        'aws_secret_access_key',
        'merchant_id',
        'user_id',
        'account_name',
    ];

    public function hasStatus($userId)
    {
        return $this->where('status', 1)
            ->where('user_id', $userId)
            ->count();
    }
}
