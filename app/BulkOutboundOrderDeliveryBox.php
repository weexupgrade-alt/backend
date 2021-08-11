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
        return $this->hasMany(BulkOutboundOrderDeliveryBoxItem::class, 'box_id');
    }

    public function delivery()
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

    public function getWeightAttribute()
    {
        return (new WeightConverter($this->calculateBoxTotalWeight(), 'g'))->getWeightInUnit('lb');
    }

    public function getLabelImageUrlAttribute()
    {
        \Log::info('id:' . uniqid('',true));
        $rawUrl = $this->attributes['label_image_url'];

        if ($rawUrl) {
            $url = Helper::ossUrl($rawUrl);

            $order = BulkOutboundOrder::find($this->delivery->order_id);
            if (($order->canMarkBarcodes() && !str_contains($url, 'label-image-of-')) || str_contains($url, 'label-of-pdfs')) {
                // 需要打水印的订单；且label url不包含label-image-of；说明已打水印，此时label是个pdf，不用再image-to-pdf
                return $url;
            } elseif ($this->delivery->isFedExChannel()) {
                return route('images-to-pdf') . '?image-urls[]=' . $url . '?x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800';
            } elseif ($this->isAutoUpsLabel()) {
                return route('images-to-pdf') . '?image-urls[]=' . $url . '?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800';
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

    public function getLabelUrls()
    {
        $url = FileStorage::disk('oss')->downloadUrl(
            $this->attributes['label_image_url']
        );

        if ($this->delivery->isFedExChannel()) {
            return $url . '?x-oss-process=image/resize,w_1200,limit_0/crop,w_1200,h_1800';
        }

        return $url . '?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800';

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
                throw new LogicException(__("exceptions.commodity-not-found", ['commodityId' => $item->commodity_id]));
            }
            $weight += $item->commodity->weight * $item->count;
        }

        return $weight;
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

    public function setLabelImageUrlAttribute($value) {
        $this->attributes['label_image_url']  = str_replace(config('filesystems.disks.oss.endpoint'), '', $value);
    }
}
