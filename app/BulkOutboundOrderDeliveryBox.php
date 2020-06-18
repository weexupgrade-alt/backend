<?php

namespace App;

use App\Exceptions\LogicException;
use zgldh\QiniuStorage\QiniuStorage;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkOutboundOrderDeliveryBox
 *
 * @property int $id
 * @property int $delivery_id
 * @property string|null $state
 * @property array|null $meta
 * @property int|null $packing_material_id
 * @property float|null $weight
 * @property string|null $weight_unit
 * @property string $type
 * @property float|null $base_shipping_charge
 * @property string|null $tracking_no
 * @property string|null $label_image_url
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\BulkOutboundOrderDelivery $delivery
 * @property-read mixed $item_ids
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrderDeliveryBoxItem[] $items
 * @property-read int|null $items_count
 * @property-read \App\PackingMaterial|null $packingMaterial
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereBaseShippingCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereDeliveryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereLabelImageUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox wherePackingMaterialId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereTrackingNo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBox whereWeightUnit($value)
 * @mixin \Eloquent
 */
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

    public function getBaseShippingChargeAttribute()
    {
        if ($this->attributes['base_shipping_charge']) {
            return $this->attributes['base_shipping_charge'];
        }

        $channel = $this->delivery->getShippingChannel();

        if (!$channel) {
            return null;
        }

        $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($this, $channel);
        $charge = $channel->getShippingPrice($order);

        $this->attributes['base_shipping_charge'] = $charge;
        $this->save();

        return $charge;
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
            if ($this->isFedex()) {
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

        imagettftext(
            $image,
            18,
            0,
            5,
            20,
            $text_color,
            storage_path('/fonts/SourceSansPro-Regular.ttf'),
            $text
        );
        imagepng($image, $path);
        imagedestroy($image);

        return $path;
    }

    public function upsLabelUrl()
    {
        $url = QiniuStorage::disk('qiniu')->downloadUrl(
            $this->attributes['label_image_url']
        );

        if ($this->isFedex()) {
            return $url . '?imageMogr2/thumbnail/1200x/crop/1200x1800';
        }

        return $url . '?imageMogr2/rotate/90/thumbnail/1200x/crop/1200x1800';
    }

    public function isAutoUpsLabel()
    {
        return $this->meta['ups_label'] ?? false;
    }

    public function isFedex()
    {
        return $this->delivery->shipping_channel_key == 'fedex';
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
