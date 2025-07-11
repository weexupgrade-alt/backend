<?php

namespace App\Models\Tiktok;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int                $id
 * @property int                $user_id
 * @property int                $third_party_shop_info_id
 * @property bool               $first_pull
 * @property bool               $enable
 * @property int                $interval_time
 * @property string             $interval_time_unit
 * @property int                $pull_time_start
 * @property int                $pull_time_end
 * @property int                $next_pull_time_start
 * @property int                $next_pull_time_end
 */
class TkPullOrderUserConfig extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $fillable = [
        'user_id',                            // 至美通用户 ID
        'third_party_shop_info_id',           // 第三方店铺信息 ID
        'first_pull',                         // 是否首次拉取
        'enable',                             // 是否启用
        'interval_time',                      // 拉取间隔
        'interval_time_unit',                 // 拉取间隔单位 MINUTE|HOUR|DAY
        'pull_time_start',                    // 本次拉取开始时间 包含
        'pull_time_end',                      // 本次拉取结束时间 不包含
        'next_pull_time_start',               // 下次拉取开始时间 包含
    ];

    protected $casts = [
        'first_pull' => 'boolean',
        'enable'     => 'boolean',
    ];


    public function tkTkPullOrderLog(): HasMany
    {
        return $this->hasMany(TkPullOrderLog::class);
    }

    public function thirdPartyShopInfo(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyShopInfo::class);
    }


    /**
     * 计算首次执行的本次拉取时间以及下次拉取时间
     *
     * @param  int  $wholeHourTime
     *
     * @return array
     */
    public function computeFirstPullTime(int $wholeHourTime): array
    {
        return [
            'pull_time_start'      => 0,
            'pull_time_end'        => $wholeHourTime,                                                               # 本次拉取结束时间点为当前脚本执行整点时间
            'next_pull_time_start' => $wholeHourTime + $this->interval_time * $this->getIntervalTimeUnitSeconds(),  # 下次拉取触发时间为当前脚本执行整点时间 + 间隔时间
        ];
    }

    /**
     * @desc 计算非首次执行的本次拉取时间以及下次拉取时间
     *
     * @param  int  $wholeHourTime
     *
     * @return array
     */
    public function computePullTime(int $wholeHourTime): array
    {
        return [
            'pull_time_start'      => $this->pull_time_end,     # 拿上次拉取结束时间点作为本次拉取订单的开始时间
            'pull_time_end'        => $wholeHourTime,           # 本次拉取结束时间点为当前脚本执行整点时间
            'next_pull_time_start' => $wholeHourTime + $this->interval_time * $this->getIntervalTimeUnitSeconds(),
        ];
    }

    /**
     * @desc 获取间隔时间单位秒数
     * @return int
     */
    private function getIntervalTimeUnitSeconds(): int
    {
        return match ($this->interval_time_unit) {
            'MINUTE' => 60,
            'HOUR' => 3600,
            'DAY' => 86400,
            default => throw new \InvalidArgumentException('Invalid interval time unit'),
        };
    }
}
