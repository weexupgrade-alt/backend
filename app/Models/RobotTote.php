<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Helper;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

/**
 * App\Models\RobotTote
 *
 * @property int $id
 * @property string $tote_sn 料箱编号
 * @property int $type_id 料箱类型ID
 * @property int $warehouse_id 所属仓库编号
 * @property bool $active 是否启用
 * @property bool $occupied 是否被占用
 * @property string|null $description 料箱描述
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\RobotToteBin[] $bins
 * @property-read int|null $bins_count
 */
class RobotTote extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'tote_sn',
        'type_id',
        'warehouse_id',
        'active',
        'description',
    ];

    /**
     * 查询指定料箱是否可用，若可用则占用
     */
    public static function occupy($toteId, $warehouseId)
    {
        $tote = self::find($toteId);
        if (!$tote) {
            throw new LogicException(Helper::trans('robot-tote.occupy.not-found'));
        }
        if ($tote->warehouse_id != $warehouseId) {
            throw new LogicException(Helper::trans('robot-tote.occupy.not-belong'));
        }
        $tote->checkAvailable();
        $tote->occupied = true;
        $tote->save();
        return $tote;
    }

    public function releaseOccupy()
    {
        $this->occupied = false;
        $this->bins->each(function ($bin) {
            $bin->occupied = false;
            $bin->save();
        });
        $this->save();
    }

    public function checkAvailable()
    {
        if (!$this->active) {
            throw new LogicException(Helper::trans('robot-tote.check-available.disabled'));
        }
        if ($this->occupied) {
            throw new LogicException(Helper::trans('robot-tote.check-available.occupied'));
        }
        return $this;
    }

    /**
     * bins
     * @return HasMany
     */
    public function bins()
    {
        return $this->hasMany(RobotToteBin::class, 'tote_id');
    }
}
