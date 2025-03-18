<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\InboundOrderStocktakeItem
 *
 * @property Commodity $commodity
 * @property ReturnPlanEntryBox $returnBox
 * @property int $id
 * @property int $stocktake_id 主表id
 * @property int $commodity_id 商品id
 * @property int $warehouse_id 仓库id
 * @property int $count 清点/上架数量
 * @property int $unqualified_count 不合格数量
 * @property int $put_item_count 已上架数量
 * @property int $entry_max_count 可上架商品最大数量
 * @property int $user_id 用户ID
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $box_id 清点对应的商品箱号，一般适用于头程
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Commodity|null $bulkCommodity
 */
class InboundOrderStocktakeItem extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    // old-model-name = WarehouseEntriesStocktakeItem
    // old-table-name = warehouse_entries_stocktake_item
    protected $table = 'inbound_order_stocktake_items';

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public function bulkCommodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     * 读取到属于哪个退仓计划的箱子
     */
    public function returnBox()
    {
        return $this->belongsTo(ReturnPlanEntryBox::class, 'box_id');
    }
}
