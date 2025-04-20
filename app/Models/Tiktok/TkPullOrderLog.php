<?php

namespace App\Models\Tiktok;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int                   $id
 * @property int                   $tk_pull_order_user_config_id
 * @property int                   $user_id
 * @property string                $batch_no
 * @property int                   $pull_time_start
 * @property int                   $pull_time_end
 * @property string                $pull_status
 * @property string                $pull_error_message
 * @property TkPullOrderUserConfig $tkPullOrderUserConfig
 */
class TkPullOrderLog extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $fillable = [
        'tk_pull_order_user_config_id', # TK拉取订单用户配置 ID
        'user_id',                      # 至美通用户 ID
        'batch_no',                     # 批次号
        'pull_time_start',              # 拉取开始时间 包含
        'pull_time_end',                # 拉取结束时间 不包含
        'pull_status',                  # 拉取状态: SUCCESS|FAIL
        'pull_error_message',           # 拉取错误信息
    ];

    public function tkPullOrderUserConfig(): BelongsTo
    {
        return $this->belongsTo(TkPullOrderUserConfig::class);
    }
}
