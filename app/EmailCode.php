<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Services\Internal\Sender\SenderService;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\EmailCode
 *
 * @property int $id
 * @property string $email
 * @property string $code
 * @property int|null $user_id
 * @property int $status
 * @property string $expire_time
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
class EmailCode extends Model
{
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'email',
        'code',
        'user_id',
        'status',
        'expire_date',
        'expire_time'
    ];

    public static function sendCode($email, $user = null)
    {
        $code = rand(100000, 999999);
        $now = Carbon::now();
        EmailCode::where('email', $email)->each(function ($item) {
            $item->status = 1;
            $item->save();
        });

        $data = [
            'code' => $code,
            'email' => $email,
            'status' => 0,
            'expire_time' => $now->addSeconds(1200),
        ];
        if ($user) {
            $data['user_id'] = $user->id;
        }
        $model = EmailCode::create($data);

        $userName = $user ? $user->username : '亲爱的用户';
        $sender = app(SenderService::class);
        return $sender->email(
            $model->email,
            'code',
            $userName,
            'zipto邮件验证码',
            [
                'userName' => $userName,
                'code' => (string)$code
            ]
        );
    }

    public static function checkCode($email, $code, $user = null)
    {
        //验证码短信验证码
        $query = EmailCode::where(['email' => $email, 'code' => $code]);
        if ($user) {
            $query->where('user_id', $user->id);
        }
        $res = $query->first();
        $error = null;
        $now = Carbon::now();

        if (!$res) {
            $error = '邮箱验证码错误';
        } elseif ($res->status == 1) {
            $error = '邮箱验证码已使用，请获取新验证码';
        } elseif ($now->gt(Carbon::parse($res->expire_time))) {
            $error = '邮箱验证码已过期，请获取新验证码';
        }

        if (is_null($error)) { //成功
            $res->status = 1;
            $res->save();
            return true;
        }
        return ['errMsg' => $error];
    }

    public static function boot()
    {
        parent::boot();
        self::observe(UserDisableObserver::class);
    }
}
