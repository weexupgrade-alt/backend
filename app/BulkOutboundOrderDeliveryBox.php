<?php

namespace App;

use App\Exceptions\LogicException;
use zgldh\QiniuStorage\QiniuStorage;
use OwenIt\Auditing\Contracts\Auditable;

class BulkOutboundOrderDeliveryBox extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'weight',
        'type',
        'packing_material_id',
        'delivery_id',
    ];

    protected $appends = ['itemIds'];

    protected $casts = [
        'meta' => 'array',
    ];

    public function items()
    {
        return $this->hasMany(
            BulkOutboundOrderDeliveryBoxItem::class,
            'box_id'
        );
    }

    public function delivery()
    {
        return $this->belongsTo(
            BulkOutboundOrderDelivery::class,
            'delivery_id'
        );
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

    public function getBaseShippingCharge()
    {
        try {
            $delivery = BulkOutboundOrderDelivery::find($this->delivery_id);
            $order = BulkOutboundOrder::find($delivery->order_id);

            if ($this->base_shipping_charge && $order->canCacheShippingCharge()) {
                return $this->base_shipping_charge;
            }

            $channel = $delivery->getShippingChannel();

            if (!$channel) {
                return 0;
            }

            $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($this, $channel);
            $charge = $channel->getShippingPrice($order);

            if ($charge > 0) {
                $this->base_shipping_charge = $charge;
                $this->save();
            }

            return $charge;
        } catch (\Exception $e) {
            \Log::info("BOX" . $this->id . " -> " . $e->getMessage());
            return 0;
        }
    }

    public function getLabelImageUrlAttribute()
    {
        $rawUrl = $this->attributes['label_image_url'];

        if ($rawUrl) {
            if (0 === strpos($rawUrl, 'http')) {
                return $rawUrl;
            }

            $url = QiniuStorage::disk('qiniu')->downloadUrl(
                $this->attributes['label_image_url']
            );
            if ($this->delivery->isFedExChannel()) {
                return route('images-to-pdf') .
                    '?image-urls[]=' .
                    $url .
                    '?imageMogr2/thumbnail/1200x/crop/1200x1800';
            } elseif ($this->isAutoUpsLabel()) {
                return route('images-to-pdf') .
                    '?image-urls[]=' .
                    $url .
                    '?imageMogr2/rotate/90/thumbnail/1200x/crop/1200x1800';
            }

            return $url;
        }

        return null;
    }

    public function barcodesImage()
    {
        $path = storage_path("app/bulk-order-box-barcodes-{$this->id}.png");

        $text = [];
        foreach ($this->items as $item) {
            $text[] = $item->commodity->barCode . " * " . $item->count;
        }
        $text = trim(implode("\n", $text), "\n");

        $image = imagecreate(200, 30 * count($this->items));
        imagecolorallocate($image, 255, 255, 255);
        $text_color = imagecolorallocate($image, 0, 0, 0);

        imagettftext($image, 18, 0, 5, 20, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), $text);
        imagepng($image, $path);
        imagedestroy($image);

        return $path;
    }

    public function upsLabelUrl()
    {
        $url = QiniuStorage::disk('qiniu')->downloadUrl(
            $this->attributes['label_image_url']
        );

        if ($this->delivery->isFedExChannel()) {
            return $url . '?imageMogr2/thumbnail/1200x/crop/1200x1800';
        }

        return $url . '?imageMogr2/rotate/90/thumbnail/1200x/crop/1200x1800';
    }

    public function isAutoUpsLabel()
    {
        return $this->meta['ups_label'] ?? false;
    }

    public function getLabel()
    {
    }

    public function calculateBoxTotalWeight()
    {
        $weight = 0;

        foreach ($this->items as $item) {
            if (!$item->commodity) {
                throw new LogicException("大宗货物所属产品不存在");
            }
            $weight += $item->commodity->weight * $item->count;
        }

        return $weight;
    }
}
