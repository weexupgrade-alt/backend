<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\AppCodeLogin
 *
 * @property int $id
 * @property string $code
 * @property int $admin_id
 * @property \Illuminate\Support\Carbon|null $used_at
 * @property \Illuminate\Support\Carbon $expired_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class AppCodeLogin extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;

    protected $casts = [
        'used_at' => 'datetime',
        'expired_at' => 'datetime',
    ];
    protected $fillable = [
        'code',
        'admin_id',
        'expired_at',
    ];

    public const DEFAULT_EXPIRE_TIME = 5; // 默认有效时间（分钟）

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->code)) {
                $model->code = self::genCode($model->admin_id);
            }
            if (empty($model->expired_at)) {
                $model->expired_at = self::expiredTime();
            }
        });
    }

    /**
     * 获取code查询
     */
    public static function getQueryFromCode($code)
    {
        return self::where('code', $code)
            ->where('expired_at', '>=', Carbon::now())
            ->whereNull('used_at');
    }
    /**
     * 生成唯一的code
     */
    public static function genCode($prefix = '')
    {
        $code = uniqid($prefix);
        $maxLimit = 0;
        while (self::getQueryFromCode($code)->count() > 0) {
            $code = uniqid($prefix);
            if ($maxLimit++ > 10) {
                throw new LogicException(Helper::trans('app-code-login.gen-code.fail'));
            }
        }
        return $code;
    }
    /**
     * 过期时间
     */
    public static function expiredTime()
    {
        return Carbon::now()->add('minutes', self::DEFAULT_EXPIRE_TIME);
    }
    /**
     * 使用Code
     */
    public static function useCode($code)
    {
        $query = self::getQueryFromCode($code);
        $codeLogin = $query->first();
        if ($codeLogin && !$codeLogin->used_at) {
            $codeLogin->used_at = Carbon::now();
            $codeLogin->save();
            return $codeLogin->admin_id;
        }
        throw new LogicException(Helper::trans('app-code-login.use-code.invalid'));
    }
}
