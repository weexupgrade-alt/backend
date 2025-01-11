<?php

namespace App;

use App\Exceptions\LogicException;
use App\Observers\ValidationTrackingObserver;
use App\Services\Logistics\Ups;
use App\Traits\HasSnowflakePrimary;
use App\Traits\OrderMaterial;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use OwenIt\Auditing\Contracts\Auditable;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

/**
 * Class BulkOutboundOrderDeliveryBox
 * @package App
 * @property int $id
 * @property string $state
 * @property array $meta
 * @property int $packing_material_id
 * @property float $weight
 * @property string $weight_unit
 * @property string $type
 * @property float|null $base_shipping_charge
 * @property string|null $tracking_no
 * @property string $label_image_url
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \App\PackingMaterial $packingMaterial
 * @property \App\OutboundOrder $order
 */
class OutboundOrderDeliveryBox extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use OrderMaterial;
    use SoftDeletes;

    public const BULK_LABEL_PRINTED = 'BulkOutboundLabelPrinted|';

    protected $table = 'outbound_order_boxes';

    public $current_order;

    public $current_delivery;

    protected $fillable = [
        'weight',
        'type',
        'packing_material_id',
        'dimension_info',
        'label_image_url'
    ];

    protected $appends = ['itemIds'];

    protected $casts = [
        'meta' => 'array',
        'dimension_info' => 'array',
    ];

    protected $hidden = ['current_order'];

    public static function boot()
    {
        parent::boot();
        // 注册观察者，监听 creating事件，进行tracking_no的参数验证
        self::observe(ValidationTrackingObserver::class);

        self::creating(function (OutboundOrderDeliveryBox $model) {

            $order = $model->order;
            if (in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
                if ($order->boxes->count() > 0) {
                    throw new LogicException('该订单类型只能创建一个箱子。');
                }
                if (!is_null($model->tracking_no)) {
                    $trackingExBoxes = OutboundOrderDeliveryBox::query()
                        ->where('tracking_no', $model->tracking_no)
                        ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
                        ->whereHas('order')
                        ->get();
                    if ($trackingExBoxes->count() > 0) {
                        $errMsg = 'Tracking ' . $model->tracking_no . ' 已存在于以下订单: ';
                        $errCount = 0;
                        foreach ($trackingExBoxes as $_box) {
                            $order = BulkOutboundOrder::query()->where("id", $model->order_id)->first();
                            if ($order) {
                                $errCount++;
                                $errMsg .= $order->orderId . ', ';
                            }
                        }
                        if ($errCount > 0) {
                            $errMsg = rtrim(rtrim($errMsg), ',');
                            throw new LogicException($errMsg);
                        }
                    }
                }
            }
        });

        self::created(function (OutboundOrderDeliveryBox $model) {
//            if (strlen($model->tracking_no) > 0) { //通知order重新生成冗余信息
//                BulkOutboundOrder::markBoxesTrackingUpdate($model->delivery_id);
//            }
        });
        self::updating(function (OutboundOrderDeliveryBox $model) {
            $order = BulkOutboundOrder::query()->where("id", $model->order_id)->first();
            if (in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
                if (!is_null($model->tracking_no) && $model->isDirty('tracking_no')) {
                    $trackingExCount = OutboundOrderDeliveryBox::where('tracking_no', $model->tracking_no)
                        ->where('id', '!=', $model->id)
                        ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
                        ->whereHas('order')
                        ->count();
                    if ($trackingExCount > 0) {
                        throw new LogicException('Tracking：' . $model->tracking_no . ' 已存在。');
                    }
                }
            }
        });
        self::updated(function (OutboundOrderDeliveryBox $model) {
//            if ($model->wasChanged('tracking_no') || $model->isDirty('tracking_no')) {
//                //通知order重新生成冗余信息
//                BulkOutboundOrder::markBoxesTrackingUpdate($model->delivery_id);
//            }
            if ($model->wasChanged('label_image_url')) {
                $printedMarkTitle = static::BULK_LABEL_PRINTED;
                Cache::forget($printedMarkTitle . $model->id);
                Helper::writeLog('debug', 'PRINT_LABELS_FORGOT_BY_BOX|' . $model->id);
            }
        });
//        self::deleting(function (OutboundOrderDeliveryBox $model) {
//            //通知order重新生成冗余信息
//            BulkOutboundOrder::markBoxesTrackingUpdate($model->delivery_id);
//        });
    }

    /**
     * 获取拥有的发货单装箱明细
     * HasMany<BulkOutboundOrderDeliveryBoxItem>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OutboundOrderDeliveryBoxItem::class, 'box_id');
    }

    /**
     * 获取所属的发货单
     * BelongsTo<BulkOutboundOrderDelivery>
     */
//    public function delivery(): BelongsTo
//    {
//        return $this->belongsTo(OutboundOrderDelivery::class, 'delivery_id');
//    }

    /**
     * @return BelongsTo
     */
    public function order()
    {
        return $this->belongsTo(OutboundOrder::class, 'order_id');
    }

    /**
     * @return BelongsTo
     */
    public function packingMaterial()
    {
        return $this->belongsTo(PackingMaterial::class, 'packing_material_id');
    }

    public function getItemIdsAttribute()
    {
        return $this->items->map(function ($item) {
            return $item->commodity_id;
        });
    }

    /**
     * @return float|int|mixed
     * @throws LogicException
     * note：当用到 weight 这个信息时，虽然表里有 weight 字段但用不上。
     * 都会用到这个当前的计算结果作为 weight;
     */
    public function getWeightAttribute()
    {
        $packingWeight =  $this->packingMaterial->weight ?? 0;
        return $this->calculateBoxTotalWeight() + $packingWeight;
    }

    public function getLabelImageUrlAttribute()
    {
        return $this->getLabelImageUrl('pdf');
    }

    /**
     * @desc 保存 label_image_url 时，将图片地址转换为 oss 相对地址
     * @param $value
     * @return void
     */
    public function setLabelImageUrlAttribute($value): void
    {
        $this->attributes['label_image_url']  = Helper::ossPath($value);
    }

    public function getLabelImageUrl($force = null)
    {
        $rawUrl = $this->attributes['label_image_url'];

        if (!$rawUrl) {
            return null;
        }

        $url = Helper::ossUrl($rawUrl);

        $order = $this->current_order;

        if (!$order) {
            $order = BulkOutboundOrder::withTrashed()->find($this->order_id);
        }

        // 需要打水印的订单；且label url不包含label-image-of；不一定已经打了水印，但一定是个pdf
        if ($order->canMarkBarcodes() && !str_contains($url, 'label-image-of-')) {
            return $url;
        }
        // 只有一个地方在调用这个方法，下面这段逻辑应该不会在被执行了 转换图片为pdf

        $prefix = '';
        if ($force === 'pdf') {
            if (str_contains($url, 'label-of-pdfs')) {
                // 如果 label_image_url 中包含 label-of-pdfs , 默认当作 PDF 不进行图片转换PDF操作
                return $url;
            }
            $prefix = route('images-to-pdf') . '?image-urls[]=';
        }

        // 去掉渠道显性判断 FedEx_GRD 5. 获取 label image 时是否裁剪图片 是
        if ('FedEx_GRD' == $this->order->shipping_channel_key) {
            /** @var ShippingChannel $shippingChannel */
            $shippingChannel = $this->order->getShippingChannel();
            if ($shippingChannel->isResizeWhenGetLabelImage()) {
                return $prefix . $url . '?x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800';
            }
        } else {
            if ($this->order->isFedExChannel()) {
                return $prefix . $url . '?x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800';
            }
        }

        if ($this->isAutoUpsLabel()) {
            return $prefix . $url . '?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800';
        }

        return $url;
    }

    public function isAutoUpsLabel()
    {
        return $this->meta['ups_label'] ?? false;
    }

    /**
     * @return bool
     * @throws LogicException
     * 大宗订单是否 billThirdParty
     */
    public function isBillThirdParty()
    {
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->order->getShippingChannel();

        if ($this->order->isUPSChannel()) {
            if ($this->order->order_type == BulkOutboundOrder::TYPE_VC) {
                return true;
            }

            // FBA或Other 且订单来自AccountID支持的仓库
            $supportWarehouses = Ups::supportThirdPartyWarehouses();
            if (($this->order->order_type == BulkOutboundOrder::TYPE_TRANSFER) && in_array($this->order->warehouse_id, $supportWarehouses)) {
                return true;
            }
        }

        // 去掉渠道显性判断 FedEx_GRD 4. 平台自提（直连）三方账号是否必填
        if ('FedEx_GRD' == $this->order->shipping_channel_key) {
            // 验证第三方账号
            if ($shippingChannel && $shippingChannel->validateThirdPartyAccount($this->order)) { /** @phpstan-ignore-line */
                return true;
            }
        } else {
            if ($this->order->isFedExChannel() || $this->order->isUPSChannel()) {
                if ($this->order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                    if (!$this->order->bill_third_party_account || !$this->order->bill_third_party_postal_code) {
                        throw new LogicException('bill third party account required.');
                    }
                    return true;
                }
            }
        }

        return false;
    }

    public function getLabel($channel = null, $boxIndex = null)
    {

        $channel = $channel ?: $this->order->getShippingChannel();
        $boxIndex = $boxIndex ?: $this->id;

        $adapter = new BulkOutboundOrderDeliveryBoxShippingAdapter($this, $channel);
        $api = $channel->getApiClassInstance($adapter);

        // 三方支付
        if ($this->isBillThirdParty()) {
            $api->setBillThirdPartyInApi($this->order->order_type);
        }

        try {
            $result = $api->getLabel();
        } catch (\Exception $exception) {
            throw new LogicException(
                '箱子' . ($boxIndex + 1) . '：' . $exception->getMessage()
            );
        }

        $this->tracking_no = $result['trackingNumber'];
        $this->label_image_url = $result['labelUrl'];
        $this->meta = array_merge($this->meta ?? [], ['ups_label' => true]);

        $this->save();
    }

    public function calculateBoxTotalWeight()
    {
        $weight = 0;

        foreach ($this->items as $item) {
            if (!$item->commodity) { /** @phpstan-ignore-line */
                throw new LogicException(__("exceptions.commodity-not-found", ['commodityId' => $item->commodity_id]));
            }
            $weight += $item->commodity->weight * $item->count;
        }

        return $weight;
    }


    /**
     * 格式化尺寸信息中的图片地址
     * @param mixed $value
     * @return mixed
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function getDimensionInfoAttribute($value)
    {
        $value = \json_decode($value, true);
        if ($value) {
            $value['dimensionImageSrc'] && $value['dimensionImageSrc'] = Helper::ossUrl($value['dimensionImageSrc']);
            $value['parcelImageSrc'] && $value['parcelImageSrc'] = Helper::ossUrl($value['parcelImageSrc']);
            return $value;
        }
    }

    public function calculateTotalVolume()
    {
        $volume = 0;

        foreach ($this->items as $item) {
            if (!$item->commodity) {
                throw new LogicException(__("exceptions.commodity-not-found", ['commodityId' => $item->commodity_id]));
            }
            $volume += $item->commodity->width * $item->commodity->height * $item->commodity->length * $item->count;
        }

        return $volume;
    }
}
