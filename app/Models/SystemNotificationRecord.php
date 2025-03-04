<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\SystemNotificationRecord
 *
 * @property int $id
 * @property int $user_id 用户ID
 * @property string $uuid 系统通知UUID
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class SystemNotificationRecord extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    //protected $table = 'system_notification_records';

    protected $fillable = [
        'user_id',
        'uuid',
    ];
}
