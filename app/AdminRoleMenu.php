<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class AdminRoleMenu extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'admin_role_id',
        'menu_keys',
        'warehouse_id',
    ];

    protected $casts = [
        'menu_keys' => 'array',
    ];
}
