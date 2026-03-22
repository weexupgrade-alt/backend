<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use App\AdminUser;

/**
 * App\Models\DailyTask
 *
 * @package App\Models
 * @property int $id
 * @property int $admin_id 管理员ID
 * @property string $type 任务类型
 * @property string $state 任务状态
 * @property string $file_url 文件地址
 * @property string|null $verify_result 验证结果
 * @property string|null $execute_result 执行结果
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\AdminUser|null $adminUser
 */
class DailyTask extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'admin_id',
        'type',
        'state'
    ];

    public const TYPE_AUTO_OUTBOUND = 'daily_task_auto_outbound';
    public const TYPE_AUTO_OUTBOUND_ON1 = 'daily_task_auto_outbound_on1';


    public const STATE_INVALID = 'invalid'; // 验证失败
    public const STATE_PROCESSING = 'processing'; // 执行中
    public const STATE_COMPLETED = 'completed'; // 已完成
    public const STATE_FAILED = 'failed'; // 失败

    public function adminUser()
    {
        return $this->belongsTo(AdminUser::class, 'admin_id');
    }
}
