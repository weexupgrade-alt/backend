<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotToteBins extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    protected $fillable = [
        'tote_id',
        'type_id',
        'warehouse_id',
        'color',
        'inner_length',
        'inner_width',
        'inner_height',
        'label_sn',
    ];
    public function tote()
    {
        return $this->belongsTo(RobotTotes::class, 'tote_id');
    }
}
