<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\Logistics\Carrier;
use App\Services\Logistics\Ups;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BulkOutboundOrderDelivery extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    public $current_order;

    protected $shipping_channel;

    const TYPE_SHIPPING_CHANNEL_UPS = 'ups';
    const TYPE_SHIPPING_CHANNEL_FEDEX = 'fedex';
    const TYPE_SHIPPING_CHANNEL_TRUCK = 'truck';
    const TYPE_SHIPPING_CHANNEL_CUSTOM = 'custom_channel';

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
    ];

    protected $appends = [
        'unfit_custom_channel_barcodes'
    ];

    protected $casts = [
        'ship_from' => 'array',
    ];

    protected $hidden = ['current_order'];

    public function shipTo()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
    }

    public function items()
    {
        return $this->hasMany(BulkOutboundOrderDeliveryItem::class, 'delivery_id');
    }

    public function boxes()
    {
        return $this->hasMany(BulkOutboundOrderDeliveryBox::class, 'delivery_id')->orderBy('id');
    }

    public function order()
    {
        return $this->belongsTo(BulkOutboundOrder::class, 'order_id');
    }

    public static function supportShippingChannels($hasTruck = false)
    {
        $channels = [
            static::TYPE_SHIPPING_CHANNEL_FEDEX,
            static::TYPE_SHIPPING_CHANNEL_UPS,
            static::TYPE_SHIPPING_CHANNEL_CUSTOM,
        ];

        if ($hasTruck) {
            $channels[] = static::TYPE_SHIPPING_CHANNEL_TRUCK;
        }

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
            if (!$commodity) {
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

            foreach ($this->boxes as $index => $box) {
                if (!$box->tracking_no || !$box->label_image_url) {
                    throw new LogicException(__("exceptions.tracking-required-for", [
                        'key' => 'Box' . ($index + 1)
                    ]));
                }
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
        return $this->shipping_channel_key == static::TYPE_SHIPPING_CHANNEL_CUSTOM;
    }

    public function isUPSChannel()
    {
        return $this->shipping_channel_key == static::TYPE_SHIPPING_CHANNEL_UPS;
    }

    public function isFedExChannel()
    {
        return $this->shipping_channel_key == static::TYPE_SHIPPING_CHANNEL_FEDEX;
    }

    public function isTruckChannel()
    {
        return $this->shipping_channel_key == static::TYPE_SHIPPING_CHANNEL_TRUCK;
    }

    public function isBillThirdParty()
    {
        if ($this->isUPSChannel()) {
            if ($this->order->type == BulkOutboundOrder::TYPE_VC) {
                return true;
            }

            // FBA或Other 且订单来自AccountID支持的仓库
            $supportWarehouses = Ups::supportThirdPartyWarehouses();
            if (($this->order->type == BulkOutboundOrder::TYPE_FBA || $this->order->type == BulkOutboundOrder::TYPE_OTHER) && in_array($this->order->warehouse_id, $supportWarehouses)) {
                return true;
            }
        }

        if ($this->isFedExChannel() || $this->isUPSChannel()) {
            if ($this->order->type == BulkOutboundOrder::TYPE_HOMEDEPOT || $this->order->type == BulkOutboundOrder::TYPE_OVERSTOCK) {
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

        if ($channelKey == static::TYPE_SHIPPING_CHANNEL_UPS) {
            $channelKey = 'UPS_Grd';
        }

        if ($channelKey == static::TYPE_SHIPPING_CHANNEL_FEDEX) {
            $channelKey = 'FedEx';
        }

        return $channelKey;
    }

    public function getShippingChannel()
    {
        $order = $this->current_order;
        if (!$order) {
            $order = BulkOutboundOrder::find($this->order_id);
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

        if ($this->shipping_channel) {
            $this->shipping_channel->mergeUserConfigChannels("bulk_outbound_order", $order->user_id);
        }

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
            if (!$model->reference_2) {
                $model->reference_2 = self::calcRef2(
                    $model->order->user_id,
                    $model->order->type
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
