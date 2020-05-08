<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkPackingMaterial
 *
 * @property int $id
 * @property string $name
 * @property float $charge
 * @property float|null $length
 * @property float|null $width
 * @property float|null $height
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial whereCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial whereHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial whereLength($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkPackingMaterial whereWidth($value)
 * @mixin \Eloquent
 */
class BulkPackingMaterial extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['name', 'charge', 'length', 'width', 'height'];
}
