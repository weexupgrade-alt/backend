<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotTotes extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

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
    public static function occupy($tote_id)
    {
        $tote = self::find($tote_id);
        if (!$tote) {
            throw new LogicException('未找到料箱');
        }
        $tote->checkAvailable();
        $tote->occupied = true;
        $tote->save();
        return $tote;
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

    public function bins()
    {
        return $this->hasMany(RobotToteBins::class, 'tote_id');
    }
}
