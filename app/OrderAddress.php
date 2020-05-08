<?php

namespace App;

use Excel;
use Illuminate\Database\Eloquent\Model;
use App\Services\ExcelReader\OrderAddressReader;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\OrderAddress
 *
 * @property int $id
 * @property string|null $country
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $fax
 * @property string|null $email
 * @property string|null $company_name
 * @property string|null $street1
 * @property string|null $street2
 * @property string|null $street3
 * @property string|null $city
 * @property string|null $state
 * @property string|null $postal_code
 * @property int $orderable_id
 * @property string $orderable_type
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $order
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereCompanyName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereContactName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereFax($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereOrderableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereOrderableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress wherePostalCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereStreet1($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereStreet2($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereStreet3($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderAddress whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class OrderAddress extends Model implements Auditable
{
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
        });
    }
}
