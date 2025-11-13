<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class LabelChangeLog extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'change_type',
        'orderable_type',
        'orderable_id',
        'label_md5',
        'label_image_url',
    ];
}
