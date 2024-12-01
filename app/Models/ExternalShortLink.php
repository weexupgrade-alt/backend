<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;
use Carbon\Carbon;

class ExternalShortLink extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;

    protected $casts = [
        'valid_before' => 'datetime',
    ];
    protected $fillable = [
        'code',
        'linkable_id',
        'linkable_type',
        'redirect_to'
    ];

    public const DEFAULT_VALID_TIME = 48; // 默认链接有效时间（小时）

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->code)) {
                $model->code = self::genCode();
            }
            if (empty($model->valid_before)) {
                $model->valid_before = self::getValidTime();
            }
        });
    }

    public function linkable()
    {
        return $this->morphTo();
    }
    public function isValid()
    {
        $validBefore = Carbon::parse($this->valid_before);
        return $this->valid && Carbon::now()->isBefore($validBefore);
    }
    public static function setInValid($linkableType, $linkableId)
    {
        return self::where('linkable_type', $linkableType)
            ->where('linkable_id', $linkableId)
            ->each(function ($item) {
                $item->valid = false;
                $item->save();
            });
    }
    public static function setOutdatedInvalid()
    {
        return self::where('valid_before', '<=', Carbon::now())
            ->each(function ($item) {
                $item->valid = false;
                $item->save();
            });
    }
    public static function genCode()
    {
        $code = uniqid();
        while (self::where([['code','=', $code],['valid','=',true]])->count() > 0) {
            $code = uniqid();
        }
        return $code;
    }
    public static function getValidTime()
    {
        return Carbon::now()->add('hours', self::DEFAULT_VALID_TIME);
    }
}
