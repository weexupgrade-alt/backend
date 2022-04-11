<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class BackendTask extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    CONST STATUS_INIT = 200;
    CONST STATUS_PROCESSING = 300;
    CONST STATUS_ENDED = 500;

    CONST TARGET_STATUS_FAILED = 100;
    CONST TARGET_STATUS_INIT = 200;
    CONST TARGET_STATUS_ENDED = 500;

    protected $table = 'backend_task';

    protected $casts = [
        'targets' => 'array',
        'params' => 'array',
        'failed_records' => 'array',
    ];

}
