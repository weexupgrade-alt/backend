<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class ChargeSchedules extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    CONST STATUS_PLANNED = 200;
    CONST STATUS_CHARGE_FAILED = 400;
    CONST STATUS_CHARGED = 500;

    protected $casts =[
        'price_table',
        'charge_items',
    ];

    /*字段：
    id
    type
    type_id
    schedule_symbol
    status
    plan_run_at
    run_at
    current_period_start
    current_period_end
    price_table
    charge_items
    supplement
    */

    public function priceTable()
    {
        return $this->price_table;
    }

    public function chargeItems()
    {
        return $this->charge_items;
    }
}
