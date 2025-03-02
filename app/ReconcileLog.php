<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\ReconcileLog
 *
 * @property int $id
 * @property string $logable_type
 * @property int $logable_id
 * @property string $status 状态 pending 待处理，ignored 忽略， processed 已处理
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $remark 备注
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read Model|\Eloquent $logable
 */
class ReconcileLog extends Model
{
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $table = 'reconcile_logs';

    public const STATUS_IGNORED = 'ignored';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_PENDING = 'pending';

    public function logable()
    {
        return $this->morphTo();
    }

    /*
        mode
        add: Store If Not Present
        put: Store
     */
    public static function record($object, $remark = '', $mode = 'add')
    {
        if ($mode == 'put') {
            $log = new self();
        } else {
            $old = self::where('logable_type', get_class($object))
                ->where('logable_id', $object->id)
                ->first();

            if ($old) {
                return;
            }

            $log = new self();
        }

        $log->logable()->associate($object);

        $happend_at = $object->created_at ?? '';

        $log->remark = $happend_at . ' ' . $remark;

        $log->save();
    }
}
