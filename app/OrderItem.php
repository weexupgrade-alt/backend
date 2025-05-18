<?php

namespace App;

use App\Jobs\UpdateOrderItemCount;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\OrderItem
 *
 * @property string|null $lock_status
 * @property \App\Commodity $commodity
 * @property \App\OutboundOrder|BulkOutboundOrder|ReturnOrder|null $orderable
 * @property int $id
 * @property int $count
 * @property int $orderable_id
 * @property string $orderable_type
 * @property int $commodity_id
 * @property string|null $state
 * @property array|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $new_barcode 新条码
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $barcode
 * @property-read mixed $declare_chinese_name
 * @property-read mixed $declare_english_name
 * @property-read mixed $declare_value
 * @property-read mixed $height
 * @property-read mixed $key
 * @property-read mixed $length
 * @property-read mixed $s_k_u
 * @property-read mixed $stocktake
 * @property-read mixed $weight
 * @property-read mixed $width
 * @property-read \Illuminate\Database\Eloquent\Collection|OutboundOrderDeliveryItemNewBarcode[] $newBarcodes
 * @property-read int|null $new_barcodes_count
 * @property-read \App\InboundOrderStocktake|null $stockTake
 */
class OrderItem extends CommonOrderItem implements Auditable
{
    use HasSnowflakePrimary;
    use SoftDeletes;
    use \OwenIt\Auditing\Auditable;

    /**
     * SKU 的库存状态：超过储位上限/有货|无货|等待补货
     */
    public const SKU_CONTAINER_INSUFFINCIENCY = 'container_insufficiency';
    public const SKU_SUFFINCIENCY = 'sufficiency';
    public const SKU_INSUFFINCIENCY = 'insufficiency';
    public const SKU_WAIT_SUPPLY = 'wait_supply';

    private $inventoryManager = null;

    protected $fillable = ['commodity_id', 'count', 'lock_status'];

    protected $casts = [
        'meta' => 'json',
    ];

    protected $appends = [
        'stocktake',
    ];

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->orderable?->orderId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function getStocktakeAttribute()
    {
        return InboundOrderStocktake::query()
            ->where('source', InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER)
            ->where('source_id', $this->id)
            ->first();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\MorphTo
     */
    public function orderable()
    {
        return $this->morphTo();
    }

    // 关联清点表
    public function stockTake()
    {
        return $this->hasOne(InboundOrderStocktake::class, 'source_id', 'id')
            ->where('source', InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER);
    }

    /**
     * commodity
     * @return BelongsTo
     */
    public function commodity()
    {
        return $this->belongsTo(Commodity::class)->withTrashed();
    }

    public function getOrder()
    {
        $order = $this->orderable;

        if (is_null($order) && $this->orderable_type == OutboundOrder::class) {
            $order = OutboundOrder::onlyTrashed()->find($this->orderable_id);
        }

        return $order;
    }

    public function orderSortingCount()
    {
        $order = $this->orderable;

        if (!is_null($order) && true === $order->isStockSufficiency()) {
            $orderSortingCount = $this->count;
        } else {
            $orderSortingCount = 0;
        }

        return $orderSortingCount;
    }

    public function otherSortingCount()
    {
        $order = $this->getOrder();

        // 总占用数量
        $totalSortingCount = $this->commodity->sortingCountByWarehouse($order->warehouse_id);

        // 其它订单占用数 = 总占用数 - 本订单占用数
        $otherSortingCount = $totalSortingCount - $this->orderSortingCount();
        if ($otherSortingCount < 0) {
            return 0;
        }

        return $otherSortingCount;
    }

    public function getInventoryManager($type)
    {
        if (!$this->inventoryManager) {
            $this->inventoryManager = $this->inventoryTypesMap()[$type];
        }
        return $this->inventoryManager;
    }

    protected function inventoryTypesMap()
    {
        return [
            InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER => new Services\Business\Inventory\Manager\OutboundOrderManager($this),
            InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER => new Services\Business\Inventory\Manager\BulkOutboundOrderManager($this),
        ];
    }

    public static function boot()
    {
        parent::boot();

        self::saved(
            function (OrderItem $model) {
                $order = $model->getOrder();
                if (!$order) {
                    return;
                }
                // 也可能是退货单，所以必须是出库单才能触发
                if (! ($order instanceof OutboundOrder)) {
                    return;
                }

                // 使用异步任务更新订单商品数量
                // UpdateOrderItemCount::dispatch($order->id);
            }
        );
    }

    public function newBarcodes()
    {
        return $this->hasMany(OutboundOrderDeliveryItemNewBarcode::class, 'item_id', 'id');
    }

    public function getKeyAttribute()
    {
        return $this->commodity_id;
    }

    public function getDeclareEnglishNameAttribute()
    {
        return $this->commodity->declareEnglishName;
    }

    public function getDeclareChineseNameAttribute()
    {
        return $this->commodity->declareChineseName;
    }

    public function getDeclareValueAttribute()
    {
        return $this->commodity->declareValue;
    }

    public function getWeightAttribute()
    {
        return $this->commodity->weight;
    }

    public function getHeightAttribute()
    {
        return $this->commodity->height;
    }

    public function getWidthAttribute()
    {
        return $this->commodity->width;
    }

    public function getLengthAttribute()
    {
        return $this->commodity->length;
    }

    public function getSKUAttribute()
    {
        return $this->commodity->SKU;
    }

    public function getBarcodeAttribute()
    {
        return $this->commodity->barCode;
    }
}
