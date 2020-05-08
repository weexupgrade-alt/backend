<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\Logistics\Carrier;
use zgldh\QiniuStorage\QiniuStorage;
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
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrderDeliveryBox[] $boxes
 * @property-read int|null $boxes_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrderDeliveryItem[] $items
 * @property-read int|null $items_count
 * @property-read \App\BulkOutboundOrder $order
 * @property-read \App\OrderAddress $shipTo
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereBillOfLanding($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereIsPartnered($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery wherePackingSlipUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereReference1($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereReference2($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereShipmentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereShipmentType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereShippingChannelKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereSubBoxType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereThirdPartOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDelivery whereWarehouseCode($value)
 * @mixin \Eloquent
 */
class BulkOutboundOrderDelivery extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'shipping_channel_key',
        'warehouse_code',
        'reference_1',
        'reference_2',
        'third_part_order_id',
        'order_id',
        'is_partnered',
        'shipment_type',
        'sub_box_type',
        'remark',
    ];

    public function shipTo()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
    }

    public function items()
    {
        return $this->hasMany(
            BulkOutboundOrderDeliveryItem::class,
            'delivery_id'
        );
    }

    public function boxes()
    {
        return $this->hasMany(
            BulkOutboundOrderDeliveryBox::class,
            'delivery_id'
        )->orderBy('created_at');
    }

    public function order()
    {
        return $this->belongsTo(BulkOutboundOrder::class, 'order_id');
    }

    public static function calcRef2($user_id, $type)
    {
        $today = date('Ymd');
        $namespace = 'bulk_delivery_ref2' . $user_id . $today . $type;
        $id = Incrementer::nextVal($namespace);
        $typeUpper = strtoupper($type);
        return "{$today}_{$user_id}_{$typeUpper}_{$id}";
    }

    public function getPackingSlipUrlAttribute()
    {
        $rawUrl = $this->attributes['packing_slip_url'];

        if ($rawUrl) {
            if (0 === strpos($rawUrl, 'http')) {
                return $rawUrl;
            }

            return QiniuStorage::disk('qiniu')->downloadUrl(
                $this->attributes['packing_slip_url']
            );
        }

        return null;
    }

    public function getBillOfLandingAttribute()
    {
        $rawUrl = $this->attributes['bill_of_landing'];

        if ($rawUrl) {
            if (0 === strpos($rawUrl, 'http')) {
                return $rawUrl;
            }

            return QiniuStorage::disk('qiniu')->downloadUrl(
                $this->attributes['bill_of_landing']
            );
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
                $commodity->storageCountByWarehouseId($warehouseId) <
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
                throw new LogicException('未选择物流渠道');
            }
        }

        // 自定义渠道需要上传箱子的 Tracking
        if ($this->isCustomChannel()) {
            foreach ($this->boxes as $index => $box) {
                if (is_null($box->tracking_no)) {
                    throw new LogicException(
                        " 箱" . ($index + 1) . "未填写Tracking"
                    );
                }
            }
        }
    }

    public function checkShip()
    {
        $ship = $this->shipTo()->first();
        if (is_null($ship)) {
            throw new LogicException("未填写地址信息");
        }

        if (is_null($ship->company_name)) {
            throw new LogicException("未填写名称");
        }

        if (is_null($ship->state)) {
            throw new LogicException("未填写州");
        }
        if (is_null($ship->city)) {
            throw new LogicException("未填写城市");
        }
        if (is_null($ship->street1)) {
            throw new LogicException("未填写地址");
        }
        if (is_null($ship->postal_code)) {
            throw new LogicException("未填写邮编");
        }
    }

    // 不符合自提渠道要求的条码
    public function unfitCustomChannelBarcodes()
    {
        $unfitBarcodes = [];

        $items = $this->items;
        foreach ($items as $item) {
            // 该货物有新条码，直接可用自提渠道
            if ($item->new_barcode) {
                continue;
            }

            // 该货物没有新条码，判断该货物所占退仓储位是否有在收费中的
            // 有收费中的储位，也可用自提渠道
            $storageItems = $item->storageItems;
            $containerInPay = false;

            foreach ($storageItems as $storageItem) {
                if (!$storageItem->currentContainer()->isFree()) {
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
        return $this->shipping_channel_key == 'custom_channel';
    }

    public function isBillThirdParty()
    {
        return $this->order->billThirdParty() &&
            $this->shipping_channel_key == 'UPS';
    }

    public function getLabel()
    {
        $channel = $this->getShippingChannel();

        if (is_null($channel)) {
            return null;
        }

        foreach ($this->boxes as $boxIndex => $box) {
            $adapter = new BulkOutboundOrderDeliveryBoxShippingAdapter(
                $box,
                $channel
            );
            $api = $this->getChannelApi($channel, $adapter);

            // 三方支付
            if ($this->isBillThirdParty()) {
                // $api->setBillThirdParty();
            }

            try {
                $result = $api->getLabel();
            } catch (LogicException $exception) {
                throw new LogicException(
                    '箱子' . ($boxIndex + 1) . '：' . $exception->getMessage()
                );
            }

            $box->tracking_no = $result['trackingNumber'];
            $box->label_image_url = $result['labelUrl'];

            $box->meta = array_merge($box->meta ?? [], ['ups_label' => true]);

            // 如果不是三方扣费 获取运费
            if (!$this->order->billThirdParty()) {
                $box->base_shipping_charge = $result['totalCharge'];
                $serviceChargeRate = $channel->getAttribute(
                    'service_charge_rate',
                    0
                );

                if ($serviceChargeRate) {
                    $box->base_shipping_charge += round(
                        $box->base_shipping_charge * $serviceChargeRate,
                        2
                    );
                }
            }

            $box->save();
        }
    }

    public function getChannelApi(ShippingChannel $channel, $adapter): Carrier
    {
        return $channel->getApiClassInstance($adapter);
    }

    public function getShippingChannel()
    {
        $channelKey = $this->shipping_channel_key;

        if ($channelKey == 'ups') {
            $channelKey = 'UPS_Grd';
        }

        if ($channelKey == 'fedex') {
            $channelKey = 'FedEx';
        }

        if (
            isset($this->shipping_channel) &&
            $this->shipping_channel->getAttribute('key') == $channelKey
        ) {
            return $this->shipping_channel;
        } else {
            $shipping_channel = ShippingChannel::get($channelKey, true);
            return $shipping_channel;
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
                throw new LogicException(
                    $item->commodity->SKU .
                        '需求数量为' .
                        $totalCount .
                        '，分箱数量为' .
                        $boxCount .
                        '。'
                );
            }
        }

        return true;
    }

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->reference_2 = self::calcRef2(
                $model->order->user_id,
                $model->order->type
            );
        });
    }
}
