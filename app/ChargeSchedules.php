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
        //'charge_items' => 'array',
        'supplement' => 'array',
        'errors' => 'array',
    ];

    public static function allPlanPriceTotal($type, $symbol)
    {
        return static::query()->where('type', $type)
            ->where('schedule_symbol', $symbol)
            ->sum('plan_price_sum');
    }

    public static function allChargedPriceTotal($type, $symbol)
    {
        return static::query()->where('type', $type)
            ->where('schedule_symbol', $symbol)
            ->leftJoin('charge_details', 'charge_details.charge_schedules_id', '=', 'charge_schedules.id')
            ->sum('charge_details.amount');
    }

    public static function countPlanPriceSum($inputPriceTable) {
        if (is_array($inputPriceTable) && isset($inputPriceTable['sum'])) {
            return $inputPriceTable['sum'];
        }
        return null;
    }

    public function chargeDetails()
    {
        return $this->hasMany(ChargeDetail::class, 'charge_schedules_id');
    }

    public function priceTable()
    {
        return $this->price_table;
    }

    public function chargeItems()
    {
        $ret = [];
        if (isset($this->price_table['items']) && is_array($this->price_table['items'])) {
            foreach($this->price_table['items'] as $v) {
                $ret[] = \App\Services\Charge\ChargeItem::fromArray($v);
            }
        }
        return $ret;
    }

    public function supplementNewMessages()
    {
        if (isset($this->supplement['newMessages'])) {
            return $this->supplement['newMessages'];
        }
        return [];
    }
}
