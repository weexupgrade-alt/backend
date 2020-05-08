<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Warehouse
 *
 * @property int $id
 * @property string|null $phone
 * @property string|null $postal_code
 * @property string|null $state
 * @property string|null $city
 * @property string|null $street1
 * @property string|null $street2
 * @property string|null $contact_name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $country
 * @property string|null $code
 * @property string $type
 * @property string $gmt_offset
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereContactName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereGmtOffset($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse wherePostalCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereStreet1($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereStreet2($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Warehouse whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Warehouse extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    const TYPE_OFFICIAL = "official";
    const TYPE_JOINED = "joined";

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

    public static function columnList($column = "id")
    {
        return self::all()
            ->pluck($column)
            ->toArray();
    }

    public function getUTCOffset($date)
    {
        // 夏令时UTC的日期范围
        $dateUTC = \Carbon\Carbon::parse($date)->setTimezone('UTC');
        $daylight = config('daylight_dates.' . $dateUTC->format("Y"));

        if (!$daylight) {
            return null;
        }

        // 冬令时的偏移量
        $offset = explode("-", $this->gmt_offset);
        $offset = -$offset[1];

        if ($dateUTC->between($daylight['from'], $daylight['to'])) {
            $offset = $offset + 1;
        }

        return $offset;
    }
}
