<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Helper;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

/**
 * App\Models\RobotToteBin
 *
 * @property \App\Models\RobotTote $tote
 * @package App\Models
 * @property int $id
 * @property int $tote_id 料箱ID
 * @property int $type_id 料箱类型ID
 * @property int $warehouse_id 所属仓库编号
 * @property string $inner_length 容器内部长
 * @property string $inner_width 容器内部宽
 * @property string $inner_height 容器内部高
 * @property string|null $color 容器颜色
 * @property string|null $label_sn 容器标签(LicensePLate)
 * @property bool $occupied 是否被占用
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class RobotToteBin extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'tote_id',
        'type_id',
        'warehouse_id',
        'color',
        'inner_length',
        'inner_width',
        'inner_height',
        'label_sn',
    ];

    /**
     * 查询指定料箱格是否可用，若可用则占用
     */
    public static function occupy($bin_id)
    {
        $bin = self::find($bin_id);
        if (!$bin) {
            throw new LogicException(Helper::trans('robot-tote-bin.occupy.not-found'));
        }
        $bin->checkAvailable();
        $bin->occupied = true;
        $bin->save();
        return $bin;
    }

    public function checkAvailable()
    {
        if (!$this->tote->active) {
            throw new LogicException(Helper::trans('robot-tote-bin.check-available.tote-disabled'));
        }
        if ($this->occupied) {
            throw new LogicException(Helper::trans('robot-tote-bin.check-available.already-occupied'));
        }
        return $this;
    }

    public function tote()
    {
        return $this->belongsTo(RobotTote::class, 'tote_id');
    }
}
