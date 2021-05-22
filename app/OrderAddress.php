<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use LogicException;

class OrderAddress extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    public $cacheFor = 3600 * 12;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'country',
        'contact_name',
        'phone',
        'fax',
        'email',
        'company_name',
        'street1',
        'street2',
        'street3',
        'city',
        'state',
        'postal_code',
    ];

    public static function fullStateToAbbr($fullState)
    {
        $data = config('shipping.state_abbr');

        foreach ($data as $row) {
            $full = strtolower(trim($row['full']));
            $abbr = $row['abbr'];

            if ($full == strtolower(trim($fullState))) {
                return $abbr;
            }
        }

        return $fullState;
    }

    public function getPostalCodeAttribute()
    {
        return str_replace('-', '', $this->attributes['postal_code']);
    }

    public function order()
    {
        return $this->morphTo('orderable');
    }

    public static function warehouse($user)
    {
        return array_merge(static::warehouseAddress($user), [
            'contact_name' => $user->nameToString() . '-' . $user->id,
        ]);
    }

    public static function custom($user, $custom)
    {
        return array_merge(static::warehouseAddress($user), [
            'contact_name' => $custom['contact_name'],
            'phone' => $custom['phone'],
        ]);
    }

    public static function warehouseAddress($user)
    {
        return Warehouse::find($user->default_warehouse)->toArray();
    }

    public static function boot()
    {
        parent::boot();

        self::saving(function ($model) {
            $state = $model->state;
            $model->state = OrderAddress::fullStateToAbbr($state);

            // 美国邮编必须为纯数字
            if ($model->country == 'US') {
                $postalCode = $model->postal_code;
                $regex = preg_match_all('/\d+/', $postalCode, $match);
                if ($regex === 0 || $regex === false || $postalCode != implode('', $match[0])) {
                    throw new LogicException("Postal code in US must be number.");
                }
            }
        });
    }
}
