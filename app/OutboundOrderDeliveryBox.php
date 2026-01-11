<?php

namespace App;

use App\Exceptions\LogicException;
use App\Observers\ValidationTrackingObserver;
use App\Traits\HasSnowflakePrimary;
use App\Helper;
use App\Jobs\Kafka\OutboundOrderDeliveryBoxLabelImageToPdf;
use App\Models\LabelChangeLog;
use App\Services\Internal\Label\LabelService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use OwenIt\Auditing\Contracts\Auditable;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Log;

/**
 * Class BulkOutboundOrderDeliveryBox
 *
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
 * @property string|null $label_md5
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\LabelChangeLog[] $labelChangeLogs
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \App\PackingMaterial $packingMaterial
 * @property \App\OutboundOrder|null $order
 * @property int|null $delivery_id 发货单id
 * @property string|null $base_shipping_additional_charge
 * @property string|null $package_type
 * @property mixed $dimension_info 尺寸信息
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property int|null $order_id 订单id
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $item_ids
 * @property \Illuminate\Database\Eloquent\Collection|\App\OutboundOrderDeliveryBoxItem[] $items
 * @property-read int|null $items_count
 */
class OutboundOrderDeliveryBox extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $api;

    //重要：如果把 order 加载起来的话，order 又会加载 boxes，会造成无限循环，需要隐藏
    protected $hidden = ['order'];

    public const BULK_LABEL_PRINTED = 'BulkOutboundLabelPrinted|';

    protected $table = 'outbound_order_boxes';

    protected $fillable = [
        'order_id',
        'weight',
        'type',
        'packing_material_id',
        'dimension_info',
        'label_image_url',
        'label_md5'
    ];

    protected $appends = ['itemIds'];

    protected $casts = [
        'meta' => 'array',
        'dimension_info' => 'array',
    ];


    public static function boot()
    {
        parent::boot();
        // 注册观察者，监听 creating事件，进行tracking_no的参数验证
        self::observe(ValidationTrackingObserver::class);

        self::creating(function (OutboundOrderDeliveryBox $model) {

            $order = $model->order;
            if (in_array($order->order_type, OutboundOrder::typesForScan())) {
                if ($order->boxes->count() > 0) {
                    throw new LogicException(Helper::trans('outbound-order-delivery-box.creating.only-one-box-allowed'));
                }
                if (!is_null($model->tracking_no)) {
                    $trackingExBoxes = OutboundOrderDeliveryBox::query()
                        ->where('tracking_no', $model->tracking_no)
                        ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
                        ->whereHas('order')
                        ->get();
                    if ($trackingExBoxes->count() > 0) {
                        $errMsg = Helper::trans('outbound-order-delivery-box.creating.tracking-exists', ['tracking' => $model->tracking_no]);
                        $errCount = 0;
                        foreach ($trackingExBoxes as $_box) {
                            $order = OutboundOrder::query()->where("id", $model->order_id)->first();
                            if ($order) {
                                $errCount++;
                                $errMsg .= $order->orderId . ', ';
                            }
                        }
                        if ($errCount > 0) {
                            $errMsg = rtrim(rtrim($errMsg), ',');
                            throw new LogicException(Helper::trans("exceptions.common.message", [
                                'message' => $errMsg
                            ]));
                        }
                    }
                }
            }
        });

        self::updating(function (OutboundOrderDeliveryBox $model) {
            /** @var OutboundOrderDeliveryBox $model */
            $order = OutboundOrder::query()->where("id", $model->order_id)->first();
            if (in_array($order->order_type, OutboundOrder::typesForScan())) {
                throw new LogicException(Helper::trans('outbound-order-delivery-box.updating.box-info-not-allowed', [
                    'type' => $order->order_type,
                    'orderId' => $order->orderId
                ]));
            }

            // 更新 label_image_url 时，进行 label 一致性检查
            // label_image_url 有值，label_md5 有值，label_image_url 有变动
            if ($model->isDirty('label_image_url') && $model->label_md5 && $model->label_image_url) {
                $model->validateLabelConsistency($model->label_image_url);
            }
        });
        self::updated(function (OutboundOrderDeliveryBox $model) {
            if ($model->wasChanged('label_image_url')) {
                $printedMarkTitle = static::BULK_LABEL_PRINTED;
                Cache::forget($printedMarkTitle . $model->id);
                Helper::writeLog('debug', 'PRINT_LABELS_FORGOT_BY_BOX|' . $model->id);
            }
        });
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->order?->orderId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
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

        $rawUrl = Helper::ossUrl($rawUrl);
        $url = $rawUrl;

        $order = $this->order;

        if (!$order) {
            $order = OutboundOrder::withTrashed()->find($this->order_id);
        }

        // 需要打水印的订单；且label url不包含label-image-of；不一定已经打了水印，但一定是个pdf
        if ($order->canMarkBarcodes() && !str_contains($url, 'label-image-of-')) {
            return $url;
        }

        if (str_contains($url, 'label-of-pdfs')) {
            // 如果 label_image_url 中包含 label-of-pdfs , 默认当作 PDF 不进行图片转换PDF操作
            return $url;
        }

        // 图片类型增加裁剪参数
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $order->getShippingChannel();
        if ($shippingChannel && $shippingChannel->isResizeWhenGetLabelImage()) { /** @phpstan-ignore-line */
            $url = $rawUrl . '?x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800';
        } elseif ($this->isAutoUpsLabel()) {
            $url = $rawUrl . '?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800';
        }

        return route('images-to-pdf') . '?image-urls[]=' . $url;
    }

    /**
     * label 修改记录
     * @return MorphMany
     */
    public function labelChangeLogs()
    {
        return $this->morphMany(LabelChangeLog::class, 'orderable');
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
        // 去掉渠道显性判断 UPS_GRD 4. 是否为 api 设置 bill thrid party 信息 是
        // 批量中转类型的出库单获取Label不传三方账号，没有billToThird相关属性 #3699
        // 「VC 同批量中转」
        // if ($shippingChannel && $shippingChannel->isSetBillThirdPartyInApi()) {
        //     if ($this->order->order_type == OutboundOrder::TYPE_VC) {
        //         return true;
        //     }

        //     // FBA或Other 且订单来自AccountID支持的仓库
        //     $supportWarehouses = Ups::supportThirdPartyWarehouses();
        //     if (($this->order->order_type == OutboundOrder::TYPE_TRANSFER) && in_array($this->order->warehouse_id, $supportWarehouses)) {
        //         return true;
        //     }
        // }

        // 去掉渠道显性判断 UPS_GRD 5. 平台自提（直连）三方账号是否必填
        // 去掉渠道显性判断 FedEx_GRD 5. 平台自提（直连）三方账号是否必填
        // 去掉渠道显性判断 FedEx_GRD_LARGE 4. 平台自提（直连）三方账号是否必填

        // 验证第三方账号
        if ($shippingChannel && true === $shippingChannel->validateThirdPartyAccount($this->order)) { /** @phpstan-ignore-line */
            return true;
        }

        return false;
    }


    public function getLabel($channel = null, $boxIndex = null)
    {
        if ($this->order && $this->order->isNotTransfer()) {
            throw new LogicException(Helper::trans('outbound-order-delivery-box.get-label.unsupported-order-type', ['type' => $this->order->order_type]));
        }

        if ($this->order->isUserDefinedChannelOrder()) {
            throw new LogicException(Helper::trans('outbound-order-delivery-box.get-label.unsupported-channel', ['channel' => $this->order->shipping_channel_key]));
        }

        $channel = $channel ?: $this->order->getShippingChannel();

        if (!$channel) {
            throw new LogicException(Helper::trans('outbound-order-delivery-box.get-label.channel-not-exist'));
        }

        $boxIndex = $boxIndex ?: $this->id;

        $adapter = new TransferOrderDeliveryBoxShippingAdapter($this, $channel);
        $api = $this->api ?? $channel->getApiClassInstance($adapter);

        // 三方支付
        if ($this->isBillThirdParty()) {
            $api->setBillThirdPartyInApi($this->order->order_type);
        }

        try {
            // 构造 label_md5 信息并保存
            $labelInfo = $api->getLabelInfoForMd5();
            if (is_array($labelInfo)) {
                $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $this->order->orderId . '-' . $this->id);
                $this->label_md5 = $labelMd5Suffix;
                $this->save();

                // 更新 adapter 中的 label_md5 属性
                $adapter->label_md5 = $this->label_md5;
            }
            $result = $api->getLabel();
        } catch (\Exception $exception) {
            throw new LogicException(
                Helper::trans('outbound-order-delivery-box.get-label.box-error', ['boxIndex' => $boxIndex + 1, 'message' => $exception->getMessage()])
            );
        }

        // 保存 label_change_logs
        $this->labelChangeLogs()->create([
            'change_type'     => 'getlabel',
            'label_image_url' => $result['labelUrl'],
            'label_md5'       => $this->label_md5,
        ]);

        $this->tracking_no = $result['trackingNumber'];
        $this->label_image_url = $result['labelUrl'];
        $this->meta = array_merge($this->meta ?? [], ['ups_label' => true]);

        $this->save();
        if (!str_contains($this->label_image_url, 'label-of-pdfs')) {
            // 图片转 pdf
            $this->labelImageToPdfByKafka();
        }
    }

    /**
     * label图片转pdf
     * @return bool
     */
    public function labelImageToPdfByKafka()
    {
        $rawUrl = $this->getRawOriginal('label_image_url');
        $rawUrl = Helper::ossUrl($rawUrl);
        $url = $rawUrl;

        if ($url == null) {
            Helper::WriteLog(
                'kafka_outbound_label_to_pdf',
                "skiped boxId : " . $this->id . " label_image_url is null "
            );
            return false;
        }

        // 图片类型增加裁剪参数
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->order->getShippingChannel();
        if ($shippingChannel && $shippingChannel->isResizeWhenGetLabelImage()) { /** @phpstan-ignore-line */
            $url = $rawUrl . '?x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800';
        } elseif ($this->isAutoUpsLabel()) {
            $url = $rawUrl . '?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800';
        }

        $taskHash = hash('sha256', 'outboundorder_delivery_box_label' . $url);

        //生产消息提交给Kafka
        $message = array();
        $message['taskHash'] = $taskHash;
        $message['taskType'] = 'OutboundOrderDeliveryBoxLabelImageToPdf';
        $message['apiType'] = 'image-convert';
        $message['ids'] = $this->id;
        $message['fileUrls'] = [$url];
        $message['labelMd5Suffix'] = $this->label_md5;

        Helper::WriteLog(
            'kafka_outbound_label_to_pdf',
            "DeliveryBoxId : " . $this->id . " dispatched message to kafka :  " . json_encode($message)
        );

        OutboundOrderDeliveryBoxLabelImageToPdf::dispatch($message);
        return true;
    }

    /**
     * 验证 label 一致性
     * @param string $labelImageUrl label 图片 url
     * @param bool $realTime 是否实时验证，默认 true
     */
    public function validateLabelConsistency(string $labelImageUrl, bool $realTime = true)
    {
        $orderId = $this->order->orderId . '-' . $this->id;
        // 类型： getlabel
        if (strpos($labelImageUrl, 'getlabel') !== false) {
            preg_match('/getlabel-[^?.]+/', $labelImageUrl, $matches);
            $labelMd5SuffixFromUrl = $matches[0] ?? 'no md5 suffix from url matched';
            $labelMd5SuffixFromDb = $this->label_md5;

            // 查询最新的 label_change_logs
            $latestLabelChangeLog = $this->labelChangeLogs()->orderByDesc('id')->first();
            $labelMd5SuffixFromLastLog = $latestLabelChangeLog?->label_md5 ?? 'no md5 suffix from last log matched';

            $waitCheckStrings = [
                'labelMd5SuffixFromUrl' => $labelMd5SuffixFromUrl,
                'labelMd5SuffixFromDb' => $labelMd5SuffixFromDb,
                'labelMd5SuffixFromLastLog' => $labelMd5SuffixFromLastLog,
            ];

            if ($realTime) {
                $labelInfo = $this->getLabelInfoForMd5();
                $waitCheckStrings['labelMd5SuffixFromNow'] = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $orderId);
            }

            LabelService::validateLabelConsistency($labelImageUrl, $waitCheckStrings, $orderId, 'getlabel');
        } else {
            $msg = "订单:{$orderId} 更新 label_image_url 异常，类型非「getlabel」, labelImageUrl:{$labelImageUrl}";
            Helper::WriteLog('validate-outbound-orders-label-consistency', $msg);
            Feishu::sendNotifyText($msg, Feishu::LEVEL_ERROR);
        }
    }

    /**
     * get label info for md5
     * @return array
     */
    public function getLabelInfoForMd5()
    {
        if ($this->order->isUserDefinedChannelOrder()) {
            return [
                'tracking_no' => $this->tracking_no,
            ];
        }

        $channel = $this->order->getShippingChannel();

        if (!$channel) {
            throw new LogicException(Helper::trans('outbound-order-delivery-box.get-label.channel-not-exist'));
        }

        $adapter = new TransferOrderDeliveryBoxShippingAdapter($this, $channel);
        $api = $this->api ?? $channel->getApiClassInstance($adapter);

        // 三方支付
        if ($this->isBillThirdParty()) {
            $api->setBillThirdPartyInApi($this->order->order_type);
        }

        return $api->getLabelInfoForMd5();
    }

    /**
     * rename label image url
     * @param string $filename
     * @return string
     */
    public function renameLabelImageUrl(string $filename)
    {
        // 包含 ignore 的文件名，直接返回原始文件名
        if (str_contains($filename, 'ignore')) {
            return $filename;
        }

        // 获取 label_md5 后缀
        $labelInfo = $this->getLabelInfoForMd5();
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $this->order->orderId . '-' . $this->id);

        $this->label_md5 = $labelMd5Suffix;
        $this->save();

        // 把文件名按照 . 分割为两部分
        $filenameParts = explode('.', $filename);

        // 把文件名的后缀替换为 label_md5 后缀
        $filenameParts[0] .= $labelMd5Suffix;
        $newFileName = implode('.', $filenameParts);

        // 重命名 label_image_url
        Helper::renameOssFile($filename, $newFileName);

        // 保存 label_change_logs
        $this->labelChangeLogs()->create([
            'change_type'     => 'getlabel',
            'label_image_url' => $newFileName,
            'label_md5'       => $this->label_md5,
        ]);

        return $newFileName;
    }

    public function calculateBoxTotalWeight()
    {
        $weight = 0;

        foreach ($this->items as $item) {
            if (!$item->commodity) { /** @phpstan-ignore-line */
                throw new LogicException(Helper::trans("exceptions.commodity-not-found", ['commodityId' => $item->commodity_id]));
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
                throw new LogicException(Helper::trans("exceptions.commodity-not-found", ['commodityId' => $item->commodity_id]));
            }
            $volume += $item->commodity->width * $item->commodity->height * $item->commodity->length * $item->count;
        }

        return $volume;
    }
}
