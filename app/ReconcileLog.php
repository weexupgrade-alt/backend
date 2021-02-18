<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class ReconcileLog extends Model implements Auditable
{
    protected $table = 'reconcile_logs';

    const STATUS_IGNORED = 'ignored';
    const STATUS_PROCESSED = 'processed';
    const STATUS_PENDING = 'pending';

    public function logable()
    {
        return $this->morphTo();
    }
}
