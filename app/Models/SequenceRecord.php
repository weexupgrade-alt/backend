<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Support\Str;

/**
 * App\Models\SequenceRecord
 *
 * @property int $id ID
 * @property string $key 序列
 * @property int $sequence_value 序列最新值
 * @property bool $persistent 持久化，不进行清理
 * @property int $expire_days 失效天数，0 为不失效
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class SequenceRecord extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use SoftDeletes;
    use HasFactory;
    use AuditableTrait;

    public static $persistentPrefix = ['commodity']; // 产品条码序列是持久化储存
    public static $skipSuffix = ['_seq']; // 跳过的后缀，比如 users_id_seq 是表字段的序列
    public static $defaultExpireDays = 0; // 过期天数

    protected $fillable = [
        'key',
        'sequence_value',
        'persistent',
        'expire_days'
    ];


    /**
     * 检查序列是否需要持久化
     */
    public static function isPersistent($namespace)
    {
        foreach (self::$persistentPrefix as $prefix) {
            if (Str::startsWith($namespace, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 检查序列是否需要跳过
     */
    public static function shouldSkip($namespace)
    {
        foreach (self::$skipSuffix as $suffix) {
            if (Str::endsWith($namespace, $suffix)) {
                return true;
            }
        }
        return false;
    }

    public static function getDefaultExpireDays()
    {
        return self::$defaultExpireDays;
    }
}
