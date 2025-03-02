<?php

namespace App\Models\Temu;

use App\Commodity;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\Temu\TemuQueryEntryItems
 *
 * @property int $id
 * @property int $temu_query_entry_id
 * @property string $stock_apply_sn 备货单号
 * @property string $cw_sku_code CW SKU 编码
 * @property int $qty 数量
 * @property int $commodity_id 关联商品ID
 * @property int $user_id 关联用户ID
 * @property-read Commodity $commodity
 * @property-read TemuQueryEntries $entry
 * @property int $query_entry_id 备货单id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class TemuQueryEntryItems extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $fillable = [
        'query_entry_id',
        'stock_apply_sn',
        'cw_sku_code',
        'qty',
        'commodity_id',
        'user_id'
    ];

    public static function boot(): void
    {
        parent::boot();
        self::created(function ($model) {
            $commodity = Commodity::where('SKU', $model->cw_sku_code)->first();
            if ($commodity) {
                if (!$model->user_id) {
                    $model->user_id = $commodity->user_id;
                }
                if (!$model->commodity_id) {
                    $model->commodity_id = $commodity->id;
                }
                $model->save();
            }
        });
    }

    public function entry(): belongsTo
    {
        return $this->belongsTo(TemuQueryEntries::class, 'query_entry_id');
    }

    public function commodity(): belongsTo
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }
}
