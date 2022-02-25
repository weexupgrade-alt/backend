<?php

namespace App;

use App\Services\SingletonPool\PoolWarehouse;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class Warehouse extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    const TYPE_OFFICIAL = 'official';
    const TYPE_JOINED = 'joined';

    protected $fillable = [
        'phone',
        'postal_code',
        'state',
        'city',
        'street1',
        'street2',
        'contact_name',
        'country',
        'code',
        'type',
        'gmt_offset',
    ];

    public static function singleton($id)
    {
        $sPool = PoolWarehouse::i();
        if (!$sPool->exists($id)) {
            $sPool->set($id, static::findOrFail($id));
        }
        return $sPool->get($id);
    }

    public static function isSupported($id)
    {
        if (!is_numeric($id)) {
            return false;
        }

        return self::find($id);
    }

    public static function byCode($code = 'IL1')
    {
        return self::where('code', $code)->first();
    }

    public static function columnList($column = 'id')
    {
        return self::all()
            ->pluck($column)
            ->toArray();
    }

    public function getUTCOffset($date)
    {
        // 夏令时UTC的日期范围
        $dateUTC = \Carbon\Carbon::parse($date)->setTimezone('UTC');
        $daylight = config('daylight_dates.' . $dateUTC->format('Y'));

        if (!$daylight) {
            return null;
        }

        // 冬令时的偏移量
        $offset = explode('-', $this->gmt_offset);
        $offset = -$offset[1];

        if ($dateUTC->between($daylight['from'], $daylight['to'])) {
            $offset = $offset + 1;
        }

        return $offset;
    }

    public function getAddress()
    {
        return $this->state . ' ' . $this->street1;
    }
}
