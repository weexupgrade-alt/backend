<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\Charge\Manager\CommodityStorageManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;


class WarehousesStorageCommodity extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;


    protected $fillable = [
        'container_id',
        'count',
        'put_on_at',
        'warehouse_id',
        'released_at',
        'last_paid_at',
        'next_paid_at',
        'last_executed_at',
        'source'
    ];

    protected $appends = ['user_id'];

    const FREE_DAYS = 31;

    public function getUserIdAttribute() {
        return $this->container->commodity->user_id;
    }

    public function container()
    {
        return $this->belongsTo(WarehousesStorage::class, 'container_id', 'container_id')->where([
            'warehouse_id' => $this->warehouse_id
        ]);
    }


    /**
     * 计算库龄（已经上架了多少天，向上取整， 满 24 小时算一天，不足一天算一天 ）
     * 如果不传时间，就按照当前时间来计算
     */
    public function putOnDays($current_time = null)
    {
        if ($this->put_on_at == null) {
            throw  new LogicException("没有上架时间");
        }
        if (!$current_time) {
            $current_time = Carbon::now();
        }
        $seconds = Carbon::parse($this->put_on_at)->diffInSeconds($current_time, true);
        return ceil($seconds / 86400);
    }


    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new CommodityStorageManager($this);
        }
        return $this->chargeManager;
    }

    public function getStorageChargeDiscount()
    {
        //TODO 对接面板获取折扣信息
        return 1;
    }
}
