<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ProfitRecord
 *
 * @property int $id
 * @property string $type
 * @property int $count
 * @property float $price
 * @property int $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord wherePrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ProfitRecord whereUserId($value)
 * @mixin \Eloquent
 */
class ProfitRecord extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['user_id', 'created_at', 'type', 'price', 'count'];
}
