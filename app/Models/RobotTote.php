<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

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
            throw new LogicException('未找到料箱');
        }
        if ($tote->warehouse_id != $warehouseId) {
            throw new LogicException('料箱不属于该仓库');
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
            throw new LogicException('料箱已被禁用');
        }
        if ($this->occupied) {
            throw new LogicException('料箱已被占用');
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
