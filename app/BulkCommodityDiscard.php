<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $count
 */
class BulkCommodityDiscard extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $guarded = [];

    public const STATE_DRAFT = 0;
    public const STATE_CONFIRM = 1;
    public const STATE_FINISHED = 2;

    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'label' => '客户ID',
                'placeholder' => '客户ID',
                'name' => 'userId',
            ],
            [
                'type' => 'tag',
                'label' => 'SKU/条码',
                'placeholder' => 'SKU/条码',
                'name' => 'multiSkuOrBarCode',
            ],
            [
                'type' => 'select',
                'label' => '订单状态',
                'placeholder' => '订单状态',
                'name' => 'state',
                'options' => 'enums.discard-commodity.state',
            ],
        ];
    }

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class)->withTrashed();
    }
}
