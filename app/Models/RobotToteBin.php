<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

/**
 * @property \App\Models\RobotTote $tote
 * @package App\Models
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
            throw new LogicException('未找到料箱格');
        }
        $bin->checkAvailable();
        $bin->occupied = true;
        $bin->save();
        return $bin;
    }

    public function checkAvailable()
    {
        if (!$this->tote->active) {
            throw new LogicException('料箱已被禁用');
        }
        if ($this->occupied) {
            throw new LogicException('料箱格已被占用');
        }
        return $this;
    }

    public function tote()
    {
        return $this->belongsTo(RobotTote::class, 'tote_id');
    }
}
