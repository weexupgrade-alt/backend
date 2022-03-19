<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class ChargeSchedules extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    CONST STATUS_PLANNED = 200;
    //CONST STATUS_PLAN_FAILED = 210;
    CONST STATUS_CHARGE_FAILED = 400;
    CONST STATUS_CHARGED = 500;

    protected $casts =[
        'price_table' => 'array',
        'charge_items' => 'array',
    ];

    //TODO 测试一下这个方法
    public function chargeDetails()
    {
        return $this->hasMany('charge_details', 'charge_schedules_id');
    }

    public function priceTable()
    {
        return $this->price_table;
    }

    public function planPriceSum()
    {
        if (isset($this->price_table['sum'])) {
            return $this->price_table['sum'];
        }
        return null;
    }

    public function chargeItems()
    {
        return $this->charge_items;
    }
}
