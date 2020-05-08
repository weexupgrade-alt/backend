<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Address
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
 * @property int $outbound_order_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\OutboundOrder $order
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereCompanyName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereContactName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereFax($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereOutboundOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address wherePostalCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereStreet1($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereStreet2($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereStreet3($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Address whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Address extends Model implements Auditable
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

    public function order()
    {
        return $this->belongsTo(OutboundOrder::class, 'outbound_order_id');
    }

    public static function from($user)
    {
        return [
            'country' => 'US',
            'phone' => '7739402691',
            'street1' => '3015 S Archer Ave',
            'postal_code' => '60608',
            'state' => 'IL',
            'city' => 'Chicago',
            'contact_name' => 'HHX-' . $user->id,
        ];
    }

    public static function warehouse($user)
    {
        return static::from($user);
    }
}
