<?php

namespace App;

use App\Exceptions\LogicException;
use App\Observers\ValidationTrackingObserver;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Contracts\Container\BindingResolutionException;
use App\Traits\OrderMaterial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use OwenIt\Auditing\Contracts\Auditable;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Container\ContainerExceptionInterface;

/**
 * Class BulkOutboundOrderDeliveryBox
 * @package App
 * @property int $id
 * @property int $delivery_id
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
 * @property \App\BulkOutboundOrderDelivery $delivery
 *
 */
class BulkOutboundOrderDeliveryBox extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use OrderMaterial;

    public const BULK_LABEL_PRINTED = 'BulkOutboundLabelPrinted|';

    public $current_order;

    public $current_delivery;

    protected $fillable = [
        'weight',
        'type',
        'packing_material_id',
        'delivery_id',
        'dimension_info',
    ];

    protected $appends = ['itemIds'];

    protected $casts = [
        'meta' => 'array',
        'dimension_info' => 'array',
    ];

    protected $hidden = ['current_order', 'current_delivery'];

    public static function boot()
    {
        parent::boot();
        // 注册观察者，监听 creating事件，进行tracking_no的参数验证
        self::observe(ValidationTrackingObserver::class);

        self::creating(function (BulkOutboundOrderDeliveryBox $model) {
            $delivery = $model->delivery;
            $order = BulkOutboundOrder::query()->where("id", $delivery->order_id)->first();
            if (in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
                if ($order->boxes->count() > 0) {
                    throw new LogicException('该订单类型只能创建一个箱子。');
                }
                if (!is_null($model->tracking_no)) {
                    $trackingExBoxes = BulkOutboundOrderDeliveryBox::query()
                        ->where('tracking_no', $model->tracking_no)
                        ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
                        ->whereHas('delivery')
                        ->get();
                    if ($trackingExBoxes->count() > 0) {
                        $errMsg = 'Tracking ' . $model->tracking_no . ' 已存在于以下订单: ';
                        $errCount = 0;
                        foreach ($trackingExBoxes as $_box) {
                            $delivery = $_box->delivery;
                            $order = BulkOutboundOrder::query()->where("id", $delivery->order_id)->first();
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

        self::created(function (BulkOutboundOrderDeliveryBox $model) {
            if (strlen($model->tracking_no) > 0) { //通知order重新生成冗余信息
                BulkOutboundOrder::markBoxesTrackingUpdate($model->delivery_id);
            }
        });
        self::updating(function (BulkOutboundOrderDeliveryBox $model) {
            $delivery = $model->delivery;
            $order = BulkOutboundOrder::query()->where("id", $delivery->order_id)->first();
            if (in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
                if (!is_null($model->tracking_no) && $model->isDirty('tracking_no')) {
                    $trackingExCount = BulkOutboundOrderDeliveryBox::where('tracking_no', $model->tracking_no)
                        ->where('id', '!=', $model->id)
                        ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
                        ->whereHas('delivery.order')
                        ->count();
                    if ($trackingExCount > 0) {
                        throw new LogicException('Tracking：' . $model->tracking_no . ' 已存在。');
                    }
                }
            }
        });
        self::updated(function (BulkOutboundOrderDeliveryBox $model) {
            if ($model->wasChanged('tracking_no') || $model->isDirty('tracking_no')) {
                //通知order重新生成冗余信息
                BulkOutboundOrder::markBoxesTrackingUpdate($model->delivery_id);
            }
            if ($model->wasChanged('label_image_url')) {
                $printedMarkTitle = static::BULK_LABEL_PRINTED;
                Cache::forget($printedMarkTitle . $model->id);
                Helper::writeLog('debug', 'PRINT_LABELS_FORGOT_BY_BOX|' . $model->id);
            }
        });
        self::deleting(function (BulkOutboundOrderDeliveryBox $model) {
            //通知order重新生成冗余信息
            BulkOutboundOrder::markBoxesTrackingUpdate($model->delivery_id);
        });
    }

    /**
     * 获取拥有的发货单装箱明细
     * HasMany<BulkOutboundOrderDeliveryBoxItem>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BulkOutboundOrderDeliveryBoxItem::class, 'box_id');
    }

    /**
     * 获取所属的发货单
     * BelongsTo<BulkOutboundOrderDelivery>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(BulkOutboundOrderDelivery::class, 'delivery_id');
    }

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

    public function getLabelImageUrl($force = null)
    {
        $rawUrl = $this->attributes['label_image_url'];

        if (!$rawUrl) {
            return null;
        }

        $url = Helper::ossUrl($rawUrl);

        $order = $this->current_order;
        $delivery = $this->current_delivery ?? $this->delivery;

        if (!$order) {
            $order = BulkOutboundOrder::withTrashed()->find($this->delivery->order_id);
        }

        // 需要打水印的订单；且label url不包含label-image-of；不一定已经打了水印，但一定是个pdf
        if ($order->canMarkBarcodes() && !str_contains($url, 'label-image-of-')) {
            return $url;
        }

        $prefix = '';
        if ($force === 'pdf') {
            if (str_contains($url, 'label-of-pdfs')) {
                // 如果 label_image_url 中包含 label-of-pdfs , 默认当作 PDF 不进行图片转换PDF操作
                return $url;
            }
            $prefix = route('images-to-pdf') . '?image-urls[]=';
        }

        if ($delivery->isFedExChannel()) {
            return $prefix . $url . '?x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800';
        }

        if ($this->isAutoUpsLabel()) {
            return $prefix . $url . '?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800';
        }

        return $url;
    }

    public function barcodesImage()
    {
        $path = storage_path("app/bulk-order-box-barcodes-{$this->id}.png");

        $text = [];
        foreach ($this->items as $item) {
            $text[] = $item->commodity->barCode . " * " . $item->count;
        }
        $text = trim(implode("\n", $text), "\n");

        $image = imagecreate(250, 30 * count($this->items));
        imagecolorallocate($image, 255, 255, 255);
        $text_color = imagecolorallocate($image, 0, 0, 0);

        imagettftext($image, 18, 0, 5, 20, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), $text);
        imagepng($image, $path);
        imagedestroy($image);

        return $path;
    }

    public function isAutoUpsLabel()
    {
        return $this->meta['ups_label'] ?? false;
    }

    public function getLabel($channel = null, $boxIndex = null)
    {
        $delivery = BulkOutboundOrderDelivery::find($this->delivery_id);

        $channel = $channel ?: $delivery->getShippingChannel();
        $boxIndex = $boxIndex ?: $this->id;

        $adapter = new BulkOutboundOrderDeliveryBoxShippingAdapter($this, $channel);
        $api = $delivery->getChannelApi($channel, $adapter);

        // 三方支付
        if ($delivery->isBillThirdParty()) {
            $api->setBillThirdPartyInApi($delivery->order->order_type);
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

    public function setLabelImageUrlAttribute($value)
    {
        $this->attributes['label_image_url']  = str_replace(config('filesystems.disks.oss.domains'), '', $value);
    }

    /**
     * @param array $table1
     * @param array $table2
     * @return bool
     */
    public static function equalPriceTable(array $table1, array $table2)
    {
        if (count($table1) != count($table2)) {
            return false;
        }
        for ($i = 0; $i < count($table1); $i++) {
            $item1 = $table1[$i];
            $item2 = $table2[$i];
            if ($item1['name'] != $item2['name']) {
                return false;
            }
            if ($item1['price'] != $item2['price']) {
                return false;
            }
        }
        return true;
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
                /** @phpstan-ignore-line */
                throw new LogicException(__("exceptions.commodity-not-found", ['commodityId' => $item->commodity_id]));
            }
            $volume += $item->commodity->width * $item->commodity->height * $item->commodity->length * $item->count;
        }

        return $volume;
    }
}
