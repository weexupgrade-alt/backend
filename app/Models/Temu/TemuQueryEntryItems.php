<?php

namespace App\Models\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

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

    public static function boot()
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

    public function entry()
    {
        return $this->belongsTo(TemuQueryEntries::class, 'query_entry_id');
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }
}
