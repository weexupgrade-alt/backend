<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\DataType\Scopes\BulkOrderTypeScope;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use App\Services\Logistics\Carrier;
use App\Services\Logistics\Ups;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkOutboundOrderDelivery
 *
 * @property int $id
 * @property int $order_id
 * @property string|null $shipping_channel_key
 * @property string|null $warehouse_code
 * @property string|null $reference_1
 * @property string|null $reference_2
 * @property string|null $third_part_order_id
 * @property string|null $packing_slip_url
 * @property mixed|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $bill_of_landing
 * @property string|null $shipment_id
 * @property bool $is_partnered
 * @property string|null $shipment_type
 * @property int $sub_box_type
 * @property array|null $ship_from
 * @property int $custom_channel 是否自提 0=不是  1=是
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrderDeliveryBox[] $boxes
 * @property-read int|null $boxes_count
 * @property-read mixed $unfit_custom_channel_barcodes
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrderDeliveryItem[] $items
 * @property-read int|null $items_count
 * @property-read \App\BulkOutboundOrder|null $order
 * @property-read \App\OrderAddress|null $shipTo
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery query()
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereBillOfLanding($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereCustomChannel($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereIsPartnered($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery wherePackingSlipUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereReference1($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereReference2($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereShipFrom($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereShipmentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereShipmentType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereShippingChannelKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereSubBoxType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereThirdPartOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrderDelivery whereWarehouseCode($value)
 * @mixin \Eloquent
 */
class BulkOutboundOrderDelivery extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    public $current_order;

    protected $shipping_channel;

    public const TYPE_SHIPPING_CHANNEL_UPS = 'UPS_GRD';
    public const TYPE_SHIPPING_CHANNEL_FEDEX = 'FedEx_GRD';
    public const TYPE_SHIPPING_CHANNEL_FEDEX_LARGE = 'FedEx_GRD_LARGE';
    public const TYPE_SHIPPING_CHANNEL_TRUCK = 'truck';

    protected $fillable = [
        'shipping_channel_key',
        'warehouse_code',
        'reference_1',
        'reference_2',
        'packing_slip_url',
        'bill_of_landing',
        'third_part_order_id',
        'ship_from',
        'order_id',
        'is_partnered',
        'shipment_type',
        'sub_box_type',
        'remark',
        'custom_channel',
    ];

    protected $appends = [
        'unfit_custom_channel_barcodes'
    ];

    protected $casts = [
        'ship_from' => 'array',
    ];

    protected $hidden = ['current_order'];

    /**
     * 在一些情况下会提前查出来了渠道配置，那么在这里进行更换
     * @param $shippingChannel
     * @return void
     */
    public function setShippingChannel($shippingChannel): void
    {
        $this->shipping_channel = $shippingChannel;
    }

    public function shipTo()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
    }

    /**
     * 获取拥有的发货单明细
     * HasMany<BulkOutboundOrderDeliveryItem>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BulkOutboundOrderDeliveryItem::class, 'delivery_id');
    }

    public function boxes()
    {
        return $this->hasMany(BulkOutboundOrderDeliveryBox::class, 'delivery_id')->orderBy('id');
    }

    public function boxesItemsBatch($batchNum = 500)
    {
        // 拿取所有箱子id
        $boxIds = $this->boxes->pluck('id')->toArray();
        // 分页查找items，并且回填到箱子内的items字段
        if (count($boxIds) <= $batchNum) {
            $boxItems = BulkOutboundOrderDeliveryBoxItem::query()->whereIn('box_id', $boxIds)->get();
        } else {
            // 切割 $boxIds，分为500个一组，多次查询 boxitem表
            $boxItems = collect([]);
            $boxIds = array_chunk($boxIds, $batchNum);
            foreach ($boxIds as $boxId) {
                $boxItems = $boxItems->merge(BulkOutboundOrderDeliveryBoxItem::query()->whereIn('box_id', $boxId)->get());
            }
        }
        $boxItems = $boxItems->groupBy('box_id')->all();
        $this->boxes->each(function ($box) use ($boxItems) {
            $box->items = $boxItems[$box->id];
        });
    }

    /**
     * 获取所属的订单
     * BelongsTo<BulkOutboundOrder>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(BulkOutboundOrder::class, 'order_id')
            ->withoutGlobalScope(OutboundOrderTypeScope::class);
    }

    public static function supportShippingChannels()
    {
        $channels = [
            static::TYPE_SHIPPING_CHANNEL_FEDEX,
            static::TYPE_SHIPPING_CHANNEL_UPS,
            static::TYPE_SHIPPING_CHANNEL_TRUCK
        ];

        return $channels;
    }

    public static function calcRef2($user_id, $type)
    {
        $today = date('Ymd');
        $namespace = 'bulk_delivery_ref2' . $user_id . $today . $type;
        $id = Incrementer::nextVal($namespace);
        $typeUpper = strtoupper($type);
        return "{$today}_{$user_id}_{$typeUpper}_{$id}";
    }

    public function getUnfitCustomChannelBarcodesAttribute()
    {
        return $this->unfitCustomChannelBarcodes();
    }

    public function getPackingSlipUrlAttribute()
    {

        $rawUrl = $this->attributes['packing_slip_url'];
        if ($rawUrl) {
            return Helper::ossUrl($rawUrl);
        }

        return null;
    }

    public function getBillOfLandingAttribute()
    {
        $rawUrl = $this->attributes['bill_of_landing'];

        if ($rawUrl) {
            return Helper::ossUrl($rawUrl);
        }

        return null;
    }

    public function stockOut(): bool
    {
        $warehouseId = $this->order->warehouse_id;
        foreach ($this->items as $item) {
            $commodity = $item->commodity;
            // 产品不存在
            if (!$commodity) { /** @phpstan-ignore-line */
                return true;
            }
            // 指定仓库产品 StorageCount小于BulkOutboundOrderDeliveryItem需求数量
            if (
                $commodity->warehouseMountedCount($warehouseId) <
                $item->count
            ) {
                return true;
            }
        }
        return false;
    }

    public function checkPackingSlip()
    {
        if (!$this->is_partnered) {
            if (is_null($this->shipping_channel_key)) {
                throw new LogicException(__("exceptions.shipping-channel-required"));
            }
        }

        // 自定义渠道需要上传箱子的 Tracking
        if ($this->isCustomChannel()) {
            // 有箱唛，不检查tracking和label
            if ($this->packing_slip_url) {
                return;
            }
        }
    }

    public function checkShip()
    {
        $ship = $this->shipTo()->first();

        if (is_null($ship)) {
            throw new LogicException(__("exceptions.address-required"));
        }

        if (is_null($ship->company_name)) {
            throw new LogicException(__("exceptions.name-required"));
        }

        if (is_null($ship->state)) {
            throw new LogicException(__("exceptions.state-required"));
        }

        if (is_null($ship->city)) {
            throw new LogicException(__("exceptions.city-required"));
        }

        if (is_null($ship->street1)) {
            throw new LogicException(__("exceptions.address-required"));
        }

        if (is_null($ship->postal_code)) {
            throw new LogicException(__("exceptions.zipcode-required"));
        }
    }

    // 不符合自提渠道要求的条码
    public function unfitCustomChannelBarcodes()
    {
        // 2022-09-30 不再限制要求换标
        return [];

        // 转运订单不检查30天无法自提的限制
        $order = $this->current_order;
        if (!$order) {
            $order = BulkOutboundOrder::find($this->order_id);
        }
        if ($order->is_transport) {
            return [];
        }

        $unfitBarcodes = [];

        foreach ($this->items as $item) {
            // 该货物有新条码，直接可用自提渠道
            if ($item->new_barcode) {
                continue;
            }

            // 该货物没有新条码，判断该货物所占退仓储位是否有在收费中的
            // 有收费中的储位，也可用自提渠道
            $storageItems = $item->storageItems;
            $containerInPay = false;

            foreach ($storageItems as $storageItem) {
                if ($storageItem->currentContainer() && !$storageItem->currentContainer()->isFree()) {
                    $containerInPay = true;
                    break;
                }
            }

            if (!$containerInPay) {
                $unfitBarcodes[] = $item->barcode;
            }
        }

        return $unfitBarcodes;
    }

    public function isCustomChannel()
    {
        return $this->custom_channel == 1;
    }

    public function isUPSChannel()
    {
        return $this->shipping_channel_key == static::TYPE_SHIPPING_CHANNEL_UPS;
    }

    public function isFedExChannel()
    {
        return $this->shipping_channel_key == static::TYPE_SHIPPING_CHANNEL_FEDEX || $this->shipping_channel_key == static::TYPE_SHIPPING_CHANNEL_FEDEX_LARGE;
    }

    public function isTruckChannel()
    {
        return $this->shipping_channel_key == static::TYPE_SHIPPING_CHANNEL_TRUCK;
    }

    public function isBillThirdParty()
    {
        if ($this->isUPSChannel()) {
            if ($this->order->order_type == BulkOutboundOrder::TYPE_VC) {
                return true;
            }

            // FBA或Other 且订单来自AccountID支持的仓库
            $supportWarehouses = Ups::supportThirdPartyWarehouses();
            if (($this->order->order_type == BulkOutboundOrder::TYPE_TRANSFER) && in_array($this->order->warehouse_id, $supportWarehouses)) {
                return true;
            }
        }

        if ($this->isFedExChannel() || $this->isUPSChannel()) {
            if ($this->order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                if (!$this->order->bill_third_party_account || !$this->order->bill_third_party_postal_code) {
                    throw new LogicException('bill third party account required.');
                }
                return true;
            }
        }

        return false;
    }

    public function getLabel()
    {
        $channel = $this->getShippingChannel();

        if (is_null($channel)) {
            throw new LogicException("Cant found channel " . $this->getShippingChannelKey());
        }

        foreach ($this->boxes as $boxIndex => $box) {
            $box->getLabel($channel, $boxIndex);
        }
    }

    public function getChannelApi(ShippingChannel $channel, $adapter): Carrier
    {
        return $channel->getApiClassInstance($adapter);
    }

    public function getShippingChannelKey()
    {
        $channelKey = $this->shipping_channel_key;

        return $channelKey;
    }

    public function getShippingChannel()
    {
        $order = $this->current_order;
        if (!$order) {
            $order = BulkOutboundOrder::withTrashed()->find($this->order_id);
        }
        $channelKey = $this->getShippingChannelKey();

        if (isset($this->shipping_channel) && $this->shipping_channel->getAttribute('key') == $channelKey) {
            return $this->shipping_channel;
        }

        $this->shipping_channel = ShippingChannel::get(
            $channelKey,
            $order->user_id,
            $order->warehouse_id,
            true
        );

        return $this->shipping_channel;
    }

    public function resetBaseShippingCharge()
    {
        foreach ($this->boxes as $box) {
            try {
                $box->base_shipping_charge = null;
                $box->base_shipping_additional_charge = null;
                $box->save();
            } catch (\Exception $e) {
                throw new LogicException($e->getMessage());
            }
        }
    }

    public function subBoxFulfilled()
    {
        $items = $this->items;
        $boxes = $this->boxes;

        foreach ($items as $item) {
            $totalCount = $item->count;

            $boxCount = 0;

            foreach ($boxes as $box) {
                foreach ($box->items as $boxItem) {
                    if ($boxItem->commodity_id == $item->commodity_id) {
                        $boxCount += $boxItem->count;
                    }
                }
            }

            if ($totalCount != $boxCount) {
                throw new LogicException($item->commodity->SKU . '需求数量为' . $totalCount . '，分箱数量为' . $boxCount . '。');
            }
        }

        return true;
    }

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
//            dd($model->order_id, $model->order()->toSql(), $model->order()->getBindings());
            if (!$model->reference_2) {
                $model->reference_2 = self::calcRef2(
                    $model->order->user_id,
                    $model->order->order_type
                );
            }
        });
    }

    public function setPackingSlipUrlAttribute($value)
    {
        $this->attributes['packing_slip_url']  = str_replace(config('filesystems.disks.oss.domains'), '', $value);
    }


    public function setBillOfLandingAttribute($value)
    {
        $this->attributes['bill_of_landing']  = str_replace(config('filesystems.disks.oss.domains'), '', $value);
    }
}
