<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class ChannelsConfig extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'channels_config';

    protected $casts = [
        'api_params' => 'array',
        'extra_params' => 'array',
        'remote_extra_price' => 'array',
    ];
}
