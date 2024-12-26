<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @deprecated 已作废，addresses表已删除
 */
class Address extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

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
