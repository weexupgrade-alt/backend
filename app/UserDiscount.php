<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UserDiscount
 *
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\User $user
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserDiscount newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserDiscount newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserDiscount query()
 * @mixin \Eloquent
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
