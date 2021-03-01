<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class ReconcileLog extends Model
{
    protected $table = 'reconcile_logs';

    const STATUS_IGNORED = 'ignored';
    const STATUS_PROCESSED = 'processed';
    const STATUS_PENDING = 'pending';

    public function logable()
    {
        return $this->morphTo();
    }

    public static function record($object, $remark = '')
    {
        $log = new self();

        $log->logable()->associate($object);

        $log->remark = now()->format('Y-m-d H:i:s') . ' ' . $remark;

        $log->save();
    }
}
