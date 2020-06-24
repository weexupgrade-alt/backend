<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

class BulkPackingMaterial extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['name', 'charge', 'length', 'width', 'height'];
}
