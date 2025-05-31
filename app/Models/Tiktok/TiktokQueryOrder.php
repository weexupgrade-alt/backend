<?php

namespace App\Models\Tiktok;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\ShippingChannel;
use Illuminate\Support\Collection;

/**
 * Class TiktokQueryOrder
 *
 * @package App\Models\Tiktok
 * @property string                                                                        $price_table
 * @property string                                                                        $order_type
 * @property string                                                                        $currency
 * @property int                                                                           $id
 * @property string                                                                        $orderId
 * @property string|null                                                                   $shipping_channel_key
 * @property string|null                                                                   $tracking_no
 * @property string|null                                                                   $ref_no
 * @property string|null                                                                   $package_type
 * @property string                                                                        $state
 * @property string|null                                                                   $type
 * @property string|null                                                                   $weight
 * @property string|null                                                                   $remark
 * @property array|null                                                                    $meta
 * @property int                                                                           $user_id
 * @property int|null                                                                      $batch_id
 * @property \Illuminate\Support\Carbon|null                                               $deleted_at
 * @property \Illuminate\Support\Carbon|null                                               $created_at
 * @property \Illuminate\Support\Carbon|null                                               $updated_at
 * @property bool                                                                          $label_fetched
 * @property array|null                                                                    $label_response
 * @property string|null                                                                   $actual_weight
 * @property string|null                                                                   $actual_length
 * @property string|null                                                                   $actual_width
 * @property string|null                                                                   $actual_height
 * @property array|null                                                                    $additional_charges
 * @property string|null                                                                   $shipping_charge
 * @property string|null                                                                   $shipping_charge_discount
 * @property string|null                                                                   $service_charge
 * @property string|null                                                                   $service_charge_rate
 * @property string|null                                                                   $fule_charge
 * @property string|null                                                                   $processing_charge
 * @property string|null                                                                   $processing_charge_discount
 * @property string|null                                                                   $packing_charge
 * @property string|null                                                                   $label_image_url
 * @property string|null                                                                   $dhl_packing_id
 * @property string|null                                                                   $dhl_packing_request_id
 * @property bool|null                                                                     $dhl_packing_is_closeout
 * @property string|null                                                                   $cn22_form_url
 * @property string|null                                                                   $shop_name
 * @property string|null                                                                   $scan_order_at
 * @property int|null                                                                      $entry_id
 * @property string|null                                                                   $sku_info
 * @property string                                                                        $dimension_unit
 * @property bool                                                                          $is_package
 * @property int                                                                           $package_id
 * @property string|null                                                                   $erp_name
 * @property string|null                                                                   $erp_order_id
 * @property int                                                                           $warehouse_id
 * @property string|null                                                                   $delivery_info
 * @property string|null                                                                   $delivered_time
 * @property string|null                                                                   $arrived_shipping_time
 * @property bool                                                                          $is_imported
 * @property bool                                                                          $osm_packing_is_closeout
 * @property array|null                                                                    $charged_meta
 * @property string|null                                                                   $charged_error
 * @property string|null                                                                   $charged_failed_at
 * @property array|null                                                                    $shipping_channel_meta
 * @property string|null                                                                   $shopify_order_id     shopify order id
 * @property string|null                                                                   $confirm_at
 * @property bool|null                                                                     $stock_sufficiency    true=有货；false=缺货；null=订单处于未确认\已结束\已删除等状态
 * @property int                                                                           $item_count           商品数量
 * @property string|null                                                                   $sort_area            拣货区域：流通区/rack,密集区/stack,混合/mix
 * @property mixed                                                                         $dimension_info       尺寸信息
 * @property \Illuminate\Support\Carbon|null                                               $robot_pick_failed_at 机器人拣货失败时间
 * @property array|null                                                                    $addtion_price_table
 * @property int                                                                           $auto_label
 * @property string|null                                                                   $bill_third_party_account
 * @property string|null                                                                   $bill_third_party_postal_code
 * @property bool                                                                          $is_mws
 * @property string|null                                                                   $shipment_id
 * @property bool                                                                          $is_transport
 * @property string|null                                                                   $last_printed_at      最后一次打印时间
 * @property string|null                                                                   $sales_name
 * @property string|null                                                                   $sales_order_id
 * @property string|null                                                                   $sales_order_meta
 * @property string|null                                                                   $source               订单来源
 * @property array|null                                                                    $state_table
 * @property array|null                                                                    $transport_meta
 * @property string|null                                                                   $type_backup          旧type备份,以后删除
 * @property bool                                                                          $is_robot_pickable    是否支持机器人拣货
 * @property string|null                                                                   $warehouse_code       仓库编码，批量中转有填写
 * @property string|null                                                                   $reference_1          参考信息1
 * @property string|null                                                                   $reference_2          参考信息2
 * @property string|null                                                                   $third_part_order_id  第三方订单id，批量创建订单时会填写
 * @property string|null                                                                   $packing_slip_url     箱唛文件
 * @property string|null                                                                   $bill_of_landing      提货单
 * @property int|null                                                                      $sub_box_type         分箱类型
 * @property array|null                                                                    $ship_from            三方直连的发货人信息
 * @property int                                                                           $custom_channel       是否自提 0=不是  1=是
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[]                    $audits
 * @property-read int|null                                                                 $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrderDeliveryBox[] $boxes
 * @property-read int|null                                                                 $boxes_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[]             $chargeDetails
 * @property-read int|null                                                                 $charge_details_count
 * @property-read mixed                                                                    $actions
 * @property-read mixed                                                                    $fule_rate
 * @property-read mixed                                                                    $has_volume_weight
 * @property-read mixed                                                                    $height
 * @property-read mixed                                                                    $length
 * @property-read mixed                                                                    $prices_table
 * @property-read mixed                                                                    $raw_label_image_url
 * @property-read mixed                                                                    $show_state
 * @property-read mixed                                                                    $sort_image_url
 * @property-read mixed                                                                    $sort_image_urls
 * @property-read mixed                                                                    $sort_index
 * @property-read mixed                                                                    $total_volume
 * @property-read mixed                                                                    $width
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OrderItem[]                $hasManyItems
 * @property-read int|null                                                                 $has_many_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OrderItem[]                $items
 * @property-read int|null                                                                 $items_count
 * @property-read \App\OrderAddress|null                                                   $shipTo
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[]          $stateLogs
 * @property-read int|null                                                                 $state_logs_count
 * @property-read \App\User                                                                $user
 * @property-read \App\Warehouse|null                                                      $warehouse
 */
class TiktokQueryOrder extends OutboundOrder
{
    protected Collection $items;

    protected object $mockOrderAddress;

    public function shipToAddress()
    {
        return $this->mockOrderAddress;
    }

    public function setMockOrderAddress(object $mockOrderAddress): void
    {
        $this->mockOrderAddress = $mockOrderAddress;
    }

    public function shipItems()
    {
        return $this->items;
    }

    public function setItems(Collection $items): void
    {
        $this->items = $items;
    }

    /**
     * @throws LogicException
     */
    public function chargeItems()
    {
        // 去掉渠道显性判断 PAC_SS 12. 费用项目是否为空
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->getShippingChannel();
        if ($shippingChannel && $shippingChannel->isChargeEmpty($this)) { /** @phpstan-ignore-line */
            return [];
        }

        return $this->getChargeManager()->chargeItemsSelected();
    }


    /**
     * @throws LogicException
     */
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $orderType = $this->getChargeOrderType();

            if (!$this->supportOrderType($orderType)) {
                throw new LogicException(Helper::trans('tiktok-query-order.get-charge-manager.unsupported-order-type'));
            }

            $this->chargeManager = $this->chargeItemsMap()[$orderType];
        }

        return $this->chargeManager;
    }

    public function getChargeOrderType()
    {
        if (!$this->chargeOrderType) {
            $this->chargeOrderType = $this->order_type ?? static::TYPE_OUTBOUND_ORDER;
        }

        return $this->chargeOrderType;
    }


    public function supportOrderType($orderType): bool
    {
        return in_array($orderType, [
            static::TYPE_OUTBOUND_ORDER,
            // static::TYPE_DIRECT_ORDER,
            // static::TYPE_RETURN_ORDER,
        ]);
    }

    public function chargeItemsMap(): array
    {
        return [
            // static::TYPE_DIRECT_ORDER => new App\services\Charge\Manager\OutboundOrderManager($this),
            static::TYPE_OUTBOUND_ORDER => new \App\Services\Charge\Manager\Tiktok\TiktokQueryOrderManager($this),
            // static::TYPE_RETURN_ORDER => new Services\Charge\Manager\ReturnOrderClaimManager($this),
        ];
    }

    /**
     * @throws LogicException
     */
    public function setCurrency(): void
    {
        $model = $this;
        $model->currency = self::getCurrencyForCondition($model);
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }
}
