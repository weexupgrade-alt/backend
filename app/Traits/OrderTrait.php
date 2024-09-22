<?php

namespace App\Traits;

use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryItem;
use App\Commodity;
use App\DataCaches;
use App\Helper;
use App\Models\OrderLogistics;
use App\Services\Charge\Manager\BulkOrderBillToThirdManager;
use App\Services\Charge\Manager\BulkOrderCustomerLabelManager;
use App\Services\Charge\Manager\BulkOrderTransferManager;
use App\Services\Charge\Manager\BulkVCOrderManager;
use App\Services\Charge\Manager\OutboundOrderManager;
use App\Services\Charge\Manager\ReturnOrderClaimManager;
use App\Warehouse;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * 本文件用于 OutboundOrder 和 BulkOutboundOrder 的共同逻辑
 */
trait OrderTrait
{
    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     * 所属仓库
     */
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * 获取订单号前缀， 都将使用 O 开头
     * @return string
     */
    public static function getOrderIdPrefix()
    {
        return 'O';
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->orderId;
    }

    public function logistics()
    {
        $this->morphMany(OrderLogistics::class, 'order');
    }

    // private function chargeItemsMap()
    // {
    //     return [
    //         static::TYPE_TRANSFER => new BulkOrderTransferManager($this),
    //         static::TYPE_CUSTOMER_LABEL => new BulkOrderCustomerLabelManager($this),
    //         static::TYPE_BILL_TO_THIRD => new BulkOrderBillToThirdManager($this),
    //         static::TYPE_VC => new BulkVCOrderManager($this),
    //         static::TYPE_OUTBOUND_ORDER => new OutboundOrderManager($this),
    //         static::TYPE_RETURN_ORDER => new ReturnOrderClaimManager($this),
    //     ];
    // }

    public function deliveries()
    {
        return $this->hasMany(BulkOutboundOrderDelivery::class, 'order_id')->orderBy('id');
    }

    public function boxes()
    {
        return $this->hasManyThrough(BulkOutboundOrderDeliveryBox::class, BulkOutboundOrderDelivery::class, 'order_id', 'delivery_id')->orderBy('id', 'asc');
    }

    /**
     * items
     * @return MorphMany|HasManyThrough
     */
    public function items()
    {
        return $this->hasManyThrough(BulkOutboundOrderDeliveryItem::class, BulkOutboundOrderDelivery::class, 'order_id', 'delivery_id');
    }

    public function makeCachedTrackings($returnArray = false, $forceRefresh = false)
    {
        $field = static::CACHE_FIELD_TRACKINGS;
        list($dataCache, $flag) = DataCaches::getRefreshFlag(static::class, $this->id, $field);
        if (false !== $flag || $forceRefresh) {
            $trackings = '';
            foreach ($this->deliveries as $delivery) {
                foreach ($delivery->boxes as $box) {
                    if (strlen($box->tracking_no) > 0) {
                        $trackings .= $box->tracking_no . '; '; //这个格式是为了让CSV导出可以直接使用
                    }
                }
            }
            $dataCache->updateCache($field, $trackings, false);
        }

        $this->cached_trackings = $dataCache->getCache($field);
        if ($returnArray) {
            return explode('; ', rtrim($this->cached_trackings, ';'));
        }
    }

    public function trackings($insertBr = false, $brCount = 2, array $forceInputArr = null)
    {
        $s = [];

        if (!is_null($forceInputArr)) {
            $boxes = $forceInputArr;
        } else {
            $boxes = $this->deliveryBoxes();
        }

        foreach ($boxes as $key => $box) {
            $tracking = is_object($box) ? $box->tracking_no : $box;
            $s = Helper::appendStr($s, $key, $tracking, $insertBr, $brCount);
        }

        return implode('', $s);
    }

    /**
     * 从缓存中生成SKU的组合。（因为暂不排除SKU被改的可能，这里没做到极致的缓存，后面有需要再做。）
     *
     * @param bool $insertBr
     * @param int $brCount
     * @param bool $withCount
     */
    public function getCachedSkus($insertBr = false, $brCount = 2, $withCount = false)
    {
        $this->makeCachedCommodities();
        $ret = [];
        for ($i = 0; $i < count($this->cached_commodities); $i++) {
            list($cId, $cCount) = $this->cached_commodities[$i];
            $bulk = Commodity::miniSingleton($cId);
            $sku = $bulk ? $bulk->SKU : "";
            if ($withCount) {
                $sku .= '*' . $cCount;
            }
            $ret = Helper::appendStr($ret, $i, $sku, $insertBr, $brCount);
        }
        return implode('', $ret);
    }

    public function makeCachedCommodities($forceRefresh = false)
    {
        $field = static::CACHE_FIELD_COMMODITIES;
        list($dataCache, $flag) = DataCaches::getRefreshFlag(static::class, $this->id, $field);
        if (false !== $flag || $forceRefresh) {
            $data = [];
            foreach ($this->deliveries as $delivery) {
                foreach ($delivery->items as $item) {
                    $data[] = [$item->commodity_id, $item->count];
                }
            }
            $dataCache->updateCache($field, $data, false);
        }

        $this->cached_commodities = $dataCache->getCache($field);
    }


    /**
     * 是否小包订单
     */
    public function isSmallOrder()
    {
        return $this->type == static::TYPE_OUTBOUND_ORDER;
    }
}
