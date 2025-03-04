<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\SmsCode
 *
 * @property int $id
 * @property string $phone
 * @property string $code
 * @property int $status
 * @property int $expire_time
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $mobile_country_code
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
class SmsCode extends Model
{
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'mobile_country_code',
        'phone',
        'code',
        'status',
        'expire_date',
        'expire_time'
    ];

    public static function checkCode($mobileCountryCode, $phone, $code)
    {
        //验证码短信验证码
        $res = SmsCode::where(['mobile_country_code' => $mobileCountryCode, 'phone' => $phone, 'code' => $code])->first();
        $error = null;

        if (!$res) {
            $error = '手机验证码错误';
        } elseif ($res->status == 1) {
            $error = '手机验证码已使用，请获取新验证码';
        } elseif (time() - $res->expire_time > 1) {
            $error = '手机验证码已过期，请获取新验证码';
        }

        if (is_null($error)) { //成功
            $res->status = 1;
            $res->save();
            return true;
        }
        return ['errMsg' => $error];
    }
}
