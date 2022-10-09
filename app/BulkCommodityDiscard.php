<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class BulkCommodityDiscard extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $guarded = [];

    const STATE_DRAFT = 0;
    const STATE_CONFIRM = 1;
    const STATE_FINISHED = 2;
    const STATE_CANCEL = 3;

}
