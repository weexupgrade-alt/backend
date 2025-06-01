<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use App\Helper;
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
            $error = Helper::trans('sms-code.check-code.code-error');
        } elseif ($res->status == 1) {
            $error = Helper::trans('sms-code.check-code.code-used');
        } elseif (time() - $res->expire_time > 1) {
            $error = Helper::trans('sms-code.check-code.code-expired');
        }

        if (is_null($error)) { //成功
            $res->status = 1;
            $res->save();
            return true;
        }
        return ['errMsg' => $error];
    }
}
