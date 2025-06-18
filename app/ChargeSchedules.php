<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ChargeSchedules
 *
 * @property int $id
 * @property string $type
 * @property int $type_id
 * @property string $schedule_symbol
 * @property int $status
 * @property string $plan_run_at
 * @property string|null $run_at
 * @property string|null $plan_price_sum
 * @property array $price_table
 * @property array|null $supplement
 * @property array|null $errors
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string $currency 多币种参数
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 */
class ChargeSchedules extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    public const STATUS_PLANNED = 200;
    public const STATUS_CHARGED = 500;

    protected $casts = [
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

    public static function countPlanPriceSum($inputPriceTable)
    {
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
            foreach ($this->price_table['items'] as $v) {
                $ret[] = \App\Services\Business\Charge\ChargeItem::fromArray($v);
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

    public function supplementEngMessages()
    {
        if (isset($this->supplement['engMessages'])) {
            return $this->supplement['engMessages'];
        }
        return [];
    }
}
