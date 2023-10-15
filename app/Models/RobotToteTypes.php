<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotToteTypes extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    protected $fillable = [
        'name',
        'outer_length',
        'outer_width',
        'outer_height',
        'bin_count',
        'inner_length',
        'inner_width',
        'inner_height',
    ];
}
