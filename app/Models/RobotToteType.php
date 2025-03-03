<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

/**
 * App\Models\RobotToteType
 *
 * @property int $id
 * @property string $name 料箱分类名称
 * @property string $outer_length 料箱自身长
 * @property string $outer_width 料箱自身宽
 * @property string $outer_height 料箱自身高
 * @property int $bin_count 料箱分格数
 * @property string $inner_length 分格内部长
 * @property string $inner_width 分格内部宽
 * @property string $inner_height 分格内部高
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class RobotToteType extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'outer_length',
        'outer_width',
        'outer_height',
        'bin_count',
        'inner_length',
        'inner_width',
        'inner_height',
    ];
}
