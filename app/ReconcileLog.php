<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;

class ReconcileLog extends Model
{
    use HasSnowflakePrimary;
    protected $table = 'reconcile_logs';

    const STATUS_IGNORED = 'ignored';
    const STATUS_PROCESSED = 'processed';
    const STATUS_PENDING = 'pending';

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
