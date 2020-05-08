<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;
use App\Exceptions\LogicException;

/**
 * App\DirectOrder
 *
 * @property int $id
 * @property string $orderId
 * @property string|null $shipping_channel_key
 * @property string|null $tracking_no
 * @property string|null $ref_no
 * @property string $package_type
 * @property string $state
 * @property string $type
 * @property float $weight
 * @property string|null $remark
 * @property array|null $meta
 * @property int $user_id
 * @property int|null $batch_id
 * @property string|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property bool $label_fetched
 * @property array|null $label_response
 * @property float|null $actual_weight
 * @property float|null $actual_length
 * @property float|null $actual_width
 * @property float|null $actual_height
 * @property array|null $additional_charges
 * @property float|null $shipping_charge
 * @property float|null $shipping_charge_discount
 * @property float|null $service_charge
 * @property float|null $service_charge_rate
 * @property float|null $fule_charge
 * @property float|null $processing_charge
 * @property float|null $processing_charge_discount
 * @property float|null $packing_charge
 * @property string|null $label_image_url
 * @property array|null $price_table
 * @property string|null $dhl_packing_id
 * @property string|null $dhl_packing_request_id
 * @property bool|null $dhl_packing_is_closeout
 * @property string|null $cn22_form_url
 * @property string|null $shop_name
 * @property string|null $scan_order_at
 * @property string $order_type
 * @property int|null $entry_id
 * @property string|null $sku_info
 * @property string $dimension_unit
 * @property bool $is_package
 * @property int $package_id
 * @property string|null $erp_name
 * @property string|null $erp_order_id
 * @property bool $fedex_packing_is_closeout
 * @property int $warehouse_id
 * @property string|null $delivery_info
 * @property string|null $delivered_time
 * @property string|null $arrived_shipping_time
 * @property bool $is_imported
 * @property bool $osm_packing_is_closeout
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $addtion_price_table
 * @property-read mixed $fule_rate
 * @property-read mixed $has_volume_weight
 * @property-read mixed $height
 * @property-read mixed $length
 * @property-read mixed $prices_table
 * @property-read mixed $raw_label_image_url
 * @property-read mixed $sort_image_url
 * @property-read mixed $sort_image_urls
 * @property-read mixed $sort_index
 * @property-read mixed $width
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OrderItem[] $items
 * @property-read int|null $items_count
 * @property-read \App\UserManagerProfit $profit
 * @property-read \App\OrderAddress $shipTo
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \App\User $user
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\UserStatement[] $userStatements
 * @property-read int|null $user_statements_count
 * @property-read \App\Warehouse $warehouse
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ShippingOrder byRefNo($ref_no)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ShippingOrder byTracking($tracking)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder confirmed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereActualHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereActualLength($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereActualWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereActualWidth($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereAdditionalCharges($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereArrivedShippingTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereBatchId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereCn22FormUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereDeliveredTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereDeliveryInfo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereDhlPackingId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereDhlPackingIsCloseout($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereDhlPackingRequestId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereDimensionUnit($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereErpName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereErpOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereFedexPackingIsCloseout($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereFuleCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereIsImported($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereIsPackage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereLabelFetched($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereLabelImageUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereLabelResponse($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereOrderType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereOsmPackingIsCloseout($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder wherePackageId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder wherePackageType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder wherePackingCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder wherePriceTable($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereProcessingCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereProcessingChargeDiscount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereRefNo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereScanOrderAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereServiceCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereServiceChargeRate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereShippingChannelKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereShippingCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereShippingChargeDiscount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereShopName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereSkuInfo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereTrackingNo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereWarehouseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectOrder whereWeight($value)
 * @mixin \Eloquent
 */
class DirectOrder extends OutboundOrder implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'outbound_orders';
    protected $morphClass = OutboundOrder::class;

    public static function getOrderIdPrefix()
    {
        return 'V';
    }

    public function beforeConfirm()
    {
        $this->validateShippingChannel();
        $this->getLabel();
    }

    public function validateShippingChannel($throw = true, $scanParams = null)
    {
        if (is_null($this->shipping_channel_key)) {
            throw new LogicException('请填写订单物流渠道');
        }

        $shippingChannel = $this->getShippingChannel();

        if (
            !$shippingChannel->canUseChannel($this->order_type, $this->user_id)
        ) {
            throw new LogicException(
                $this->shipping_channel_key . '渠道不可用 请选择其他渠道'
            );
        }

        if ($shippingChannel->getAttribute('use_remote_zone') == 'true') {
            $codeList = config('shipping.remote_area_zone');
            $zipCode = substr($this->getCustomPostalCode(), 0, 5);
            if (in_array($zipCode, $codeList)) {
                throw new LogicException(
                    '邮编' . $this->getCustomPostalCode() . '不在服务区域内'
                );
            }

            $zipCode = substr($this->getCustomPostalCode(), 0, 3);
            if (in_array($zipCode, $codeList)) {
                throw new LogicException(
                    '邮编' . $this->getCustomPostalCode() . '不在服务区域内'
                );
            }
        }

        if ($this->hasPriceBeforeLabel()) {
            $this->getShippingPrice();
        }
    }

    public function getMorphClass()
    {
        return $this->morphClass;
    }

    protected function confirmToState()
    {
        return static::STATE_SORTED;
    }

    public function itemsWeight()
    {
        $shippingChannelKey = $this->shipping_channel_key;

        if (in_array($shippingChannelKey, static::normalChannelKeys())) {
            return 28;
        } elseif (in_array($shippingChannelKey, static::plusChannelKeys())) {
            return 470;
        } elseif (in_array($shippingChannelKey, static::mixChannelKeys())) {
            $weight = $this->attributes['weight'];
            return $weight;

            // if ($weight && $weight > 0 && $weight < 453.59) {
            //     return $weight * 0.99;
            // } elseif ($weight && $weight > 453.59) {
            //     return 470;
            // }
        }

        return 0;
    }

    public static function normalChannelKeys()
    {
        return ['ZIPTO_LTWT', 'ZIPTO_EXP', 'FedEx'];
    }

    public static function plusChannelKeys()
    {
        return ['DHL_EC_Expedited_Max', 'ZIPTO_EXP_PLUS', 'ZIPTO_PS'];
    }

    public static function mixChannelKeys()
    {
        return ['ZIPTO_USPS'];
    }

    public static function channelKeys()
    {
        $channels = array_merge(
            static::normalChannelKeys(),
            static::plusChannelKeys(),
            static::mixChannelKeys()
        );
        sort($channels);
        return $channels;
    }

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->order_type = 'direct_order';
        });

        static::addGlobalScope('order_type', function ($builder) {
            $builder->where('order_type', 'direct_order');
        });
    }
}
