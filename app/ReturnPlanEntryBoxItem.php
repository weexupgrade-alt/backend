<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ReturnPlanEntryBoxItem
 *
 * @property \App\Commodity $commodity
 * @property int $id
 * @property int $count
 * @property int $commodity_id
 * @property int $box_id
 * @property int $mounted_count
 * @property string|null $state
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\ReturnPlanEntryBox $box
 * @property-read \App\InboundOrder|null $entry
 * @property-read mixed $bar_code
 * @property-read mixed $declare_chinese_name
 * @property-read mixed $declare_english_name
 * @property-read mixed $declare_value
 * @property-read mixed $is_first_entry
 * @property-read mixed $is_in_order
 * @property-read mixed $s_k_u
 * @property-read mixed $weight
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
            /** @phpstan-ignore-next-line */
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
    }
}
