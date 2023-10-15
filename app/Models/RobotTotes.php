<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotTotes extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    protected $fillable = [
        'tote_sn',
        'type_id',
        'warehouse_id',
        'active',
        'description',
    ];

    public function bins()
    {
        return $this->hasMany(RobotToteBins::class, 'robot_tote_id');
    }
}
