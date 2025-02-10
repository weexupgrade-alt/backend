<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property \App\Commodity $commodity
 */
class ReturnPlanEntryBoxItem extends InboundOrderBoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = ['commodity_id', 'count', 'box_id', 'mounted_count'];

    protected $appends = [
        'SKU',
        'barCode',
    ];

    //由于父类里指定了$table，所以子类需要重写$table
    protected $table = 'return_plan_entry_box_items';

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->box?->entry?->entryId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id')->withTrashed();
    }

    public function box()
    {
        return $this->belongsTo(ReturnPlanEntryBox::class, 'box_id');
    }

    public function getSKUAttribute()
    {
        return $this->commodity->SKU;
    }

    public function getBarCodeAttribute()
    {
        return $this->commodity->barCode;
    }

    public static function boot()
    {
        parent::boot();

        // 进行创建时，查看准备创建的业务内是否存在准备合并的产品
//        self::observe(CommodityMergeBuCreatedObserver::class);
    }
}
