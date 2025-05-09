<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UserDiscount
 *
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\User $user
 */
class UserDiscount extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $casts = [
        'discounts' => 'json',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
