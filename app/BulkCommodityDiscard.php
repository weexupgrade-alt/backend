<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $count
 */
class BulkCommodityDiscard extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $guarded = [];

    public const STATE_DRAFT = 0;
    public const STATE_CONFIRM = 1;
    public const STATE_FINISHED = 2;

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class)->withTrashed();
    }
}
